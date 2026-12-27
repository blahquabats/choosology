<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class GuideHelpersTest extends TestCase
{
	protected function setUp(): void
	{
		$_COOKIE = array();
		unset($_SESSION['user']);
	}

	public function testRegistriesCoverPhase1Signals(): void
	{
		$events = choosology_guide_event_registry();
		$this->assertArrayHasKey('feature_first_seen', $events);
		$features = choosology_guide_feature_registry();
		foreach (array('graph_editor', 'ledger', 'clipboard', 'view', 'first_login') as $key) {
			$this->assertArrayHasKey($key, $features);
			$this->assertNotSame('', $features[$key]['label']);
		}
	}

	public function testInterpolateReplacesKnownTokensAndStripsTags(): void
	{
		$text = choosology_guide_interpolate(
			'Hello {user}, this is {feature}. <b>{body}</b>',
			array('user' => 'Ada', 'feature' => 'the graph editor', 'body' => 'Screens are nodes.')
		);
		$this->assertSame('Hello Ada, this is the graph editor. Screens are nodes.', $text);
	}

	public function testThemeRejectsUnsafeColors(): void
	{
		$tokens = choosology_guide_theme_tokens(array(
			'accent' => 'red; background:url(http://evil)',
			'paper' => '#ABCDEF',
			'ink' => '#123',
		));
		$this->assertSame('#c4a35a', $tokens['accent']);
		$this->assertSame('#abcdef', $tokens['paper']);
		$this->assertSame('#123', $tokens['ink']);
	}

	public function testSelectOffersOnFirstSeen(): void
	{
		$picked = choosology_guide_select_interaction(
			array($this->graphInteraction()),
			$this->ctx(array())
		);
		$this->assertNotNull($picked);
		$this->assertSame('first_graph_editor', $picked['key']);
	}

	/** Steps an admin adds to a page people know already are said to them too. */
	public function testWhatWasSaidIsWhatCountsNotWhetherThePageWasSeen(): void
	{
		$mine = $this->graphInteraction();
		$this->assertNotNull(choosology_guide_select_interaction(array($mine), $this->ctx(array())));
		$said = array($mine['key'] => array('status' => 'completed', 'beat_id' => ''));
		$this->assertNull(choosology_guide_select_interaction(array($mine), $this->ctx(array('progress' => $said))));
		$this->assertSame(array('graph_editor'), choosology_guide_features_here(array($mine), array(), 'classic', 'logged_in'));
		$this->assertSame(array(), choosology_guide_features_here(array($mine), $said, 'classic', 'logged_in'));
		$this->assertSame(array(), choosology_guide_features_here(array($mine), array(), 'lite', 'logged_in'));
	}

	public function testEveryStepCanBeClosed(): void
	{
		$tour = null;
		foreach (choosology_guide_interaction_seed() as $row) {
			$tour = $row['key'] === 'first_login_tour' ? $row : $tour;
		}
		$first = $tour['beats'][0];
		$this->assertSame(array('start_writing', 'start_reading', 'show_around', 'leave_alone'), choosology_guide_beat_choice_ids($first), 'it asks first');
		$at = array('status' => 'in_progress', 'beat_id' => $first['id']);
		$this->assertSame('home', choosology_guide_apply_choice($tour, $at, 'show_around', time())['beat_id']);
		$this->assertTrue(choosology_guide_apply_choice($tour, $at, 'start_writing', time())['finished'], 'the rest of the tour is skipped');
		$this->assertSame('completed', choosology_guide_apply_choice($tour, $at, 'close', time())['status']);
		$said = choosology_guide_present($tour, choosology_guide_mascot_seed()[0], $at, array('user' => 'Ada', 'name' => 'Lab Guide', 'feature' => 'the lab', 'feature_key' => 'first_login', 'surface' => 'classic'));
		$this->assertSame('Welcome to the lab, Ada! What would you like to do first?', $said['beat']['text']);
		$offer = $this->graphInteraction();
		$offer['beats'][0]['role'] = 'offer_help';
		$this->assertSame('dismissed', choosology_guide_apply_choice($offer, array('status' => 'offered', 'beat_id' => $offer['beats'][0]['id']), 'close', time())['status'], 'no to an offer');
		$this->assertFalse(choosology_guide_apply_choice($tour, $at, 'made_up', time())['ok']);
		foreach (choosology_guide_choice_registry() as $id => $c) {
			$this->assertNotSame('', choosology_guide_choice_effect($id));
		}
	}

	public function testSelectResumesOpenProgressAfterSeen(): void
	{
		$picked = choosology_guide_select_interaction(
			array($this->graphInteraction()),
			$this->ctx(array(
				'progress' => array(
					'first_graph_editor' => array('status' => 'in_progress', 'beat_id' => 'explain'),
				),
			))
		);
		$this->assertNotNull($picked);
		$this->assertSame('first_graph_editor', $picked['key']);
	}

	public function testSelectSkipsActiveSnoozeAndReturnsAfterItExpires(): void
	{
		$now = strtotime('2026-10-10 12:00:00');
		$active = choosology_guide_select_interaction(
			array($this->graphInteraction()),
			$this->ctx(array(
				'now' => $now,
				'progress' => array(
					'first_graph_editor' => array(
						'status' => 'snoozed',
						'beat_id' => 'offer',
						'snooze_until' => '2026-10-11 12:00:00',
					),
				),
			))
		);
		$this->assertNull($active);

		$expired = choosology_guide_select_interaction(
			array($this->graphInteraction()),
			$this->ctx(array(
				'now' => $now,
				'progress' => array(
					'first_graph_editor' => array(
						'status' => 'snoozed',
						'beat_id' => 'offer',
						'snooze_until' => '2026-10-09 12:00:00',
					),
				),
			))
		);
		$this->assertNotNull($expired);
	}

	public function testSelectFiltersSurfaceAudienceAndPriority(): void
	{
		$liteOnly = $this->graphInteraction();
		$liteOnly['key'] = 'lite_only';
		$liteOnly['surface'] = 'lite';
		$liteOnly['priority'] = 1;

		$loggedIn = $this->graphInteraction();
		$loggedIn['key'] = 'members';
		$loggedIn['audience'] = 'logged_in';
		$loggedIn['priority'] = 50;

		$general = $this->graphInteraction();
		$general['key'] = 'general';
		$general['priority'] = 80;

		$surface = choosology_guide_select_interaction(
			array($liteOnly),
			$this->ctx(array('surface' => 'classic'))
		);
		$this->assertNull($surface);

		$anon = choosology_guide_select_interaction(
			array($loggedIn),
			$this->ctx(array('audience' => 'anonymous'))
		);
		$this->assertNull($anon);

		$picked = choosology_guide_select_interaction(
			array($general, $loggedIn),
			$this->ctx(array('audience' => 'logged_in'))
		);
		$this->assertNotNull($picked);
		$this->assertSame('members', $picked['key']);
	}

	public function testMascotSwapChangesLineAndTheme(): void
	{
		$interaction = $this->graphInteraction();
		$ada = $this->mascot('ada', 'Ada here. First time in {feature}?');
		$ada['theme'] = array('accent' => '#112233', 'paper' => '#abcdef', 'ink' => '#010101');
		$bo = $this->mascot('bo', 'Bo speaking about {feature}.');
		$bo['theme'] = array('accent' => '#445566', 'paper' => '#ffffff', 'ink' => '#000000');

		$offerA = choosology_guide_present($interaction, $ada, null, array(
			'feature' => 'the graph editor',
			'feature_key' => 'graph_editor',
			'user' => 'testuser',
		));
		$offerB = choosology_guide_present($interaction, $bo, null, array(
			'feature' => 'the graph editor',
			'feature_key' => 'graph_editor',
			'user' => 'testuser',
		));
		$this->assertNotNull($offerA);
		$this->assertNotNull($offerB);
		$this->assertSame('Ada here. First time in the graph editor?', $offerA['beat']['text']);
		$this->assertSame('Bo speaking about the graph editor.', $offerB['beat']['text']);
		$this->assertSame('#112233', $offerA['mascot']['theme']['accent']);
		$this->assertSame('#445566', $offerB['mascot']['theme']['accent']);
		$this->assertSame('Show me, Ada', $offerA['beat']['choices'][0]['label']);
		$this->assertSame('Show me, Bo', $offerB['beat']['choices'][0]['label']);
	}

	public function testMissingLineFallsBackToBodyThenNeutral(): void
	{
		$mascot = $this->mascot('quiet', '');
		$mascot['lines'] = array();
		$body = choosology_guide_resolve_line($mascot, 'explain', 'Fallback copy', array(
			'feature' => 'the Ledger',
		));
		$this->assertSame('Fallback copy', $body);

		$neutral = choosology_guide_resolve_line($mascot, 'offer_help', '', array(
			'feature' => 'the Ledger',
		));
		$this->assertSame('Want a hand with the Ledger?', $neutral);
	}

	public function testApplyChoiceAdvancesSnoozesAndDismisses(): void
	{
		$interaction = $this->graphInteraction();
		$now = strtotime('2026-10-10 12:00:00');
		$progress = array('status' => 'offered', 'beat_id' => 'offer');

		$next = choosology_guide_apply_choice($interaction, $progress, 'accept', $now);
		$this->assertTrue($next['ok']);
		$this->assertSame('in_progress', $next['status']);
		$this->assertSame('explain', $next['beat_id']);
		$this->assertFalse($next['finished']);

		$done = choosology_guide_apply_choice($interaction, array(
			'status' => 'in_progress',
			'beat_id' => 'settings',
		), 'done', $now);
		$this->assertSame('completed', $done['status']);
		$this->assertTrue($done['finished']);

		$snooze = choosology_guide_apply_choice($interaction, $progress, 'later', $now);
		$this->assertSame('snoozed', $snooze['status']);
		$this->assertSame('2026-10-11 12:00:00', $snooze['snooze_until']);

		$dismiss = choosology_guide_apply_choice($interaction, $progress, 'decline', $now);
		$this->assertSame('dismissed', $dismiss['status']);
		$this->assertTrue($dismiss['finished']);

		$bad = choosology_guide_apply_choice($interaction, $progress, 'done', $now);
		$this->assertFalse($bad['ok']);
	}

	public function testFirstLoginTourEndsWithThreeChoices(): void
	{
		$rows = choosology_guide_interaction_seed();
		$tour = null;
		foreach ($rows as $row) {
			if (($row['key'] ?? '') === 'first_login_tour') {
				$tour = $row;
				break;
			}
		}
		$this->assertIsArray($tour);
		$tour['enabled'] = true;
		$beats = $tour['beats'];
		$last = $beats[count($beats) - 1];
		$this->assertSame('choose', $last['id']);
		$ids = choosology_guide_beat_choice_ids($last);
		$this->assertSame(array('start_writing', 'start_reading', 'leave_alone'), $ids);

		$mascot = $this->mascot('lab', 'unused');
		$progress = array('status' => 'in_progress', 'beat_id' => 'choose');
		$offer = choosology_guide_present($tour, $mascot, $progress, array(
			'feature' => 'the lab',
			'feature_key' => 'first_login',
			'user' => 'Ada',
			'surface' => 'classic',
		));
		$this->assertIsArray($offer);
		$labels = array();
		foreach ($offer['beat']['choices'] as $choice) {
			$labels[] = $choice['label'];
		}
		$this->assertSame(array('Write something', 'Read something', 'Leave me alone'), $labels);
		$this->assertSame('', $offer['beat']['highlight']);

		$now = strtotime('2026-12-05 12:00:00');
		$write = choosology_guide_apply_choice($tour, $progress, 'start_writing', $now);
		$this->assertSame('completed', $write['status']);
		$this->assertSame('#/mystuff/experiments', choosology_guide_choice_destination('start_writing', 'classic'));
		$this->assertSame('#/home', choosology_guide_choice_destination('start_writing', 'classic', false), 'Home asks for a first title');
		$this->assertStringEndsWith('/lite/write.php', choosology_guide_choice_destination('start_writing', 'lite', false), '3.1 has its own writing pages');
		$this->assertSame('#/browse', choosology_guide_choice_destination('start_reading', 'classic'));

		$alone = choosology_guide_apply_choice($tour, $progress, 'leave_alone', $now);
		$this->assertSame('dismissed', $alone['status']);
		$this->assertSame('', choosology_guide_choice_destination('leave_alone', 'classic'));
	}

	public function testRenderPanelEscapesTextAndUsesTheme(): void
	{
		$offer = array(
			'interaction_key' => 'first_graph_editor',
			'feature' => 'graph_editor',
			'mascot' => array(
				'name' => 'Lab Guide',
				'portrait_url' => '/images/mascots/lab_guide/offer.png',
				'theme' => array('accent' => '#112233', 'paper' => '#abcdef', 'ink' => '#010101'),
			),
			'beat' => array(
				'id' => 'offer',
				'text' => '<script>alert(1)</script>',
				'choices' => array(
					array('id' => 'accept', 'label' => 'Show me'),
				),
			),
		);
		$html = choosology_guide_render_panel($offer, 'classic');
		$this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
		$this->assertStringContainsString('--guide-accent:#112233', $html);
		$this->assertStringContainsString('data-guide-choice="accept"', $html);
		$this->assertStringNotContainsString('<script>alert', $html);

		$lite = choosology_guide_render_panel($offer, 'lite', array(
			'action' => '/lite/guide.php',
			'next' => 'view.php?id=4',
		));
		$this->assertStringContainsString('<form method="post"', $lite);
		$this->assertStringContainsString('name="choice" value="accept"', $lite);
		$this->assertStringContainsString('value="view.php?id=4"', $lite);
	}

	public function testSafeReturnRejectsOffsitePaths(): void
	{
		/* lite/guide.php returns through the shared choosology_safe_lite_page(). */
		$this->assertSame('view.php?id=4&screen=2', choosology_safe_lite_page('view.php?id=4&screen=2'));
		$this->assertSame('index.php', choosology_safe_lite_page('https://evil.example/'));
		$this->assertSame('index.php', choosology_safe_lite_page('../connect.php'));
		$this->assertSame('ledger.php', choosology_safe_lite_page('lite/ledger.php'));
		$this->assertStringContainsString('choosology_safe_lite_page(', (string) file_get_contents(CHOOSOLOGY_ROOT . '/lite/guide.php'));
	}

	public function testGuideFlagAndCookie(): void
	{
		$this->assertTrue(choosology_guide_flag_on('on'));
		$this->assertTrue(choosology_guide_flag_on(1));
		$this->assertFalse(choosology_guide_flag_on('off'));
		$this->assertFalse(choosology_guide_flag_on('0'));
		$this->assertTrue(choosology_guide_cookie_enabled());
		choosology_guide_cookie_set(false);
		$this->assertFalse(choosology_guide_cookie_enabled());
		$this->assertFalse(choosology_guide_enabled(null));
	}

	/**
	 * @param array<string, mixed> $overrides
	 * @return array<string, mixed>
	 */
	private function ctx(array $overrides): array
	{
		return array_merge(array(
			'event' => 'feature_first_seen',
			'feature' => 'graph_editor',
			'surface' => 'classic',
			'audience' => 'logged_in',
			'now' => strtotime('2026-10-10 12:00:00'),
			'progress' => array(),
		), $overrides);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function graphInteraction(): array
	{
		$rows = choosology_guide_interaction_seed();
		$row = $rows[0];
		$row['enabled'] = true;
		return $row;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function mascot(string $key, string $offerLine): array
	{
		return array(
			'key' => $key,
			'display_name' => ucfirst($key),
			'enabled' => true,
			'is_default' => false,
			'theme' => array('accent' => '#c4a35a', 'paper' => '#f4ecd8', 'ink' => '#1c1a16'),
			'lines' => array(
				'offer_help' => array($offerLine),
				'explain' => array('{body}'),
			),
			'choices' => array(
				'accept' => 'Show me, ' . ucfirst($key),
				'decline' => 'No',
				'later' => 'Later',
				'done' => 'Got it',
			),
			'portraits' => array(
				'offer' => 'images/mascots/lab_guide/offer.png',
				'explain' => 'images/mascots/lab_guide/explain.png',
			),
		);
	}

	public function testRewordedLinesReplaceOnlyTheOriginals(): void
	{
		$old = array_key_first(choosology_guide_reworded_lines());
		$new = choosology_guide_reworded_lines()[$old];
		$beats = array(
			array('id' => 'home', 'body' => $old, 'body_lite' => 'An admin wrote this.', 'choices' => array('next')),
			array('id' => 'offer', 'body' => '', 'choices' => array('done')),
		);
		$after = choosology_guide_reword_beats($beats);
		$this->assertSame($new, $after[0]['body']);
		$this->assertSame('An admin wrote this.', $after[0]['body_lite']);
		$this->assertSame($beats[1], $after[1]);
		$this->assertSame($after, choosology_guide_reword_beats($after), 'nothing left to do the second time');

		$seed = json_encode(choosology_guide_interaction_seed(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		foreach (choosology_guide_reworded_lines() as $before => $now) {
			$this->assertStringNotContainsString($before, $seed);
		}
	}
}
