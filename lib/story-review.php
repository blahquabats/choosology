<?php
declare(strict_types=1);

/**
 * Reviewing a story by reading it: the whole of it in one document (storyreview.php), for the
 * Adventure Review queue. Admins only; the page checks. Admin text, so not in the catalogs.
 *
 * The queue is stories somebody reported (lib/story-reports.php), then what waits for a decision
 * (review_status 'pending'), held stories first, and then
 * every listed story nobody has labelled: those published before content labels existed. They stay
 * listed while they wait. Nothing marks them; they leave the queue when a moderator or their
 * author says what is in them.
 */

require_once __DIR__ . '/adventure-review-helpers.php';
require_once __DIR__ . '/publish-check.php';
require_once __DIR__ . '/story-reports.php';

/** SQL: listed, and never labelled by anyone. */
function choosology_story_review_unlabelled_sql(string $alias = 'a'): string
{
	return "($alias.avail IN ('public', 'restricted') AND $alias.labels_stated = '')";
}

/** @return list<int> everything in the queue, in the order to read it: reported, held, new, then the older ones most played first */
function choosology_story_review_queue(mysqli $db): array
{
	$old = choosology_story_review_unlabelled_sql('a');
	$reported = 'EXISTS (SELECT 1 FROM story_reports r WHERE r.adv = a.id AND r.' . CHOOSOLOGY_STORY_REPORT_WAITING . ')';
	return array_map('intval', array_column(choosology_db_all($db, "SELECT a.id FROM advs a
		WHERE a.review_status = 'pending' OR $old OR (a.avail IN ('public', 'restricted', 'private') AND $reported)
		ORDER BY $reported DESC, a.review_status <> 'pending', IF(a.review_status = 'pending', a.review_hold, 0) DESC,
			IF(a.review_status = 'pending', COALESCE(a.published, a.edited), NULL), a.play_starts DESC, a.id"), 'id'));
}

/** @return list<array{id:int,title:string,user:string,avail:string,published:string,plays:int,words:int}> the older ones, for the Admin page */
function choosology_story_review_unlabelled(mysqli $db): array
{
	return array_map(static fn(array $r): array => array(
		'id' => (int) $r['id'], 'title' => choosology_title_text($r['title']), 'user' => (string) $r['user'], 'avail' => (string) $r['avail'],
		'published' => substr((string) $r['published'], 0, 10), 'plays' => (int) $r['play_starts'], 'words' => (int) $r['totalwordcount'],
	), choosology_db_all($db, 'SELECT a.id, a.title, a.user, a.avail, COALESCE(a.published, a.created) AS published, a.play_starts, a.totalwordcount
		FROM advs a WHERE ' . choosology_story_review_unlabelled_sql('a') . " AND a.review_status <> 'pending' ORDER BY a.play_starts DESC, a.id"));
}

/** Pure: the story to read after this one, going round; null when there is no other. */
function choosology_story_review_after(array $queue, int $id): ?int
{
	$at = array_search($id, $queue, true);
	$rest = $at === false ? $queue : array_merge(array_slice($queue, $at + 1), array_slice($queue, 0, $at));
	return $rest[0] ?? null;
}

/**
 * A story to read, with everything the publish check hears in it now. Null unless it is listed, or
 * private and reported or waiting: nobody else's private story, and no draft, can be read here.
 *
 * @return array{adv:array<string,mixed>,screens:list<array<string,mixed>>,findings:list<array<string,mixed>>}|null
 */
function choosology_story_review_open(mysqli $db, int $id): ?array
{
	$adv = choosology_db_one($db, 'SELECT * FROM advs a WHERE id = ? AND ' . choosology_story_report_readable_sql('a'), array($id));
	if ($adv === null) {
		return null;
	}
	$screens = choosology_db_all($db, 'SELECT id, name, text, choice1, choice2, choice3, choice4, choice5, choice6, choice7, choice8
		FROM advscreens WHERE advused = ? AND IFNULL(deleted, 0) NOT IN (1, \'1\') ORDER BY id', array((string) $id));
	return array(
		'adv' => $adv,
		'screens' => $screens,
		'findings' => choosology_publish_check_run(choosology_publish_check_story((string) $adv['title'], (string) $adv['description'], (string) $adv['tags'], $screens, (int) $adv['begin'])),
	);
}

/**
 * Marks the words the check found, so they can be jumped to: ids "found-<label>-1", "-2", ...
 * Give it each piece of the document in turn; it keeps count.
 */
final class ChoosologyStoryReviewMarks
{
	private string $pattern = '';
	/** @var array<string,string> word => label */
	private array $labels = array();
	/** @var array<string,int> label => places marked */
	public array $count = array();

	/** @param list<array<string,mixed>> $findings */
	public function __construct(array $findings)
	{
		foreach ($findings as $f) {
			foreach ($f['items'] as $item) {
				if ($item['word'] !== '') {
					$this->labels[$item['word']] ??= $f['label'] ?? $f['category'];
				}
			}
		}
		$words = array_map('strval', array_keys($this->labels));
		usort($words, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
		if ($words) {
			$this->pattern = '~(?<![\p{L}\p{N}])(?:' . implode('|', array_map(
				static fn(string $w): string => strtr(preg_quote($w, '~'), array(' ' => '[\s\-]+', "'" => "['\u{2019}]")),
				$words
			)) . ')(?![\p{L}\p{N}])~iu';
		}
	}

	/** @param string $html clean HTML (never what an author typed) */
	public function in(string $html): string
	{
		if ($this->pattern === '') {
			return $html;
		}
		$out = '';
		foreach (preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: array() as $i => $piece) {
			$out .= $i % 2 === 1 ? $piece : $this->mark($piece);
		}
		return $out;
	}

	private function mark(string $text): string
	{
		$plain = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$out = '';
		$from = 0;
		if (preg_match_all($this->pattern, $plain, $m, PREG_OFFSET_CAPTURE)) {
			foreach ($m[0] as [$word, $at]) {
				$key = mb_strtolower(str_replace("\u{2019}", "'", preg_replace('/[\s\-]+/u', ' ', $word) ?? $word), 'UTF-8');
				$label = $this->labels[$key] ?? 'other';
				$n = $this->count[$label] = ($this->count[$label] ?? 0) + 1;
				$out .= htmlspecialchars(substr($plain, $from, $at - $from), ENT_QUOTES, 'UTF-8')
					. '<mark id="found-' . $label . '-' . $n . '" title="' . htmlspecialchars(choosology_story_review_label_name($label), ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($word, ENT_QUOTES, 'UTF-8') . '</mark>';
				$from = $at + strlen($word);
			}
		}
		return $from === 0 ? $text : $out . htmlspecialchars(substr($plain, $from), ENT_QUOTES, 'UTF-8');
	}
}

function choosology_story_review_label_name(string $label): string
{
	return in_array($label, CHOOSOLOGY_CONTENT_LABELS, true) ? choosology_label_text($label)[0] : ($label === 'minor' ? 'Someone under 18' : 'Something else');
}
