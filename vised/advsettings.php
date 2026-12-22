<?php
/*
 * Experiment settings panel, loaded into #advsettingscontents by vised/vised.js.
 * Behaviour lives in scripts/adv-settings.js (ChoosologyAdvSettings.init());
 * looks in style/editor-panels.css, shared with the screen editor.
 */
define('CHOOSOLOGY_RAW_REQUEST', true);
require_once __DIR__ . '/../connect.php';
require_once __DIR__ . '/../auxfuncs.php';
require_once __DIR__ . '/../lib/choice-blind.php';
choosology_choice_blind_ensure_schema($db);

$advid = choosology_get_int('advid');
if ($advid < 1) {
	echo '<div class="error">' . th('editor.settings.error_invalid') . '</div>';
	return;
}
if (empty($_SESSION['user'])) {
	echo '<div class="error">' . th('editor.settings.sign_in') . '</div>';
	return;
}
$user = (string) $_SESSION['user'];

$adv = choosology_db_one($db, 'SELECT * FROM advs WHERE id = ? AND user = ? LIMIT 1', array($advid, $user));
if (!is_array($adv)) {
	echo '<div class="error">' . th('editor.settings.not_found') . '</div>';
	return;
}

$screens = choosology_db_all(
	$db,
	"SELECT id, name FROM advscreens WHERE advused = ? AND IFNULL(deleted,0) NOT IN (1, '1') ORDER BY name ASC",
	array((string) $advid)
);

$h = static function ($s): string {
	return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
};
/* Stored plain fields, as the author typed them (older rows may hold tags or entities). */
$plain = static function ($s): string {
	return html_entity_decode(strip_tags((string) $s), ENT_QUOTES, 'UTF-8');
};
$avail = (string) ($adv['avail'] ?? 'none');
if (!in_array($avail, array('none', 'private', 'public', 'restricted'), true)) {
	$avail = 'none';
}
if (!function_exists('choosology_adventure_review_normalize_flags')) {
	require_once __DIR__ . '/../lib/adventure-review-helpers.php';
}
choosology_adventure_review_ensure_schema($db);
$contentFlags = choosology_adventure_review_normalize_flags((string) ($adv['content_flags'] ?? ''));
$reviewStatus = (string) ($adv['review_status'] ?? 'none');
$reviewHold = (int) ($adv['review_hold'] ?? 0) === 1;
$beginVal = trim((string) ($adv['begin'] ?? ''));
$picVal = trim((string) ($adv['pic'] ?? ''));
$bgpicVal = (int) ($adv['bgpic'] ?? 0);
$colors = array(
	'bg' => choosology_css_color_or($adv['bg'] ?? '', '#ffffff'),
	'box' => choosology_css_color_or($adv['box'] ?? '', '#ccddff'),
	'border' => choosology_css_color_or($adv['border'] ?? '', '#9999cc'),
	'textcolor' => choosology_css_color_or($adv['textcolor'] ?? '', ''),
	'linkcolor' => choosology_css_color_or($adv['linkcolor'] ?? '', ''),
);
$borderwidth = max(0, min(20, (int) ($adv['borderwidth'] ?? 2)));
/** Border widths the dropdown offers: 0 (none) to this many px. */
const CHOOSOLOGY_BORDER_WIDTH_CHOICES = 10;
/* The colours stored in the story's text and choice styles: what "Automatic" starts from. */
$styleColor = static function ($style): string {
	return preg_match('/(?:^|;)\s*color\s*:\s*([^;]+)/i', htmlspecialchars_decode((string) $style), $m)
		? choosology_css_color_or(trim($m[1]), '') : '';
};
$defaultFontKey = choosology_adv_default_font_key($adv);
if (function_exists('choosology_ensure_digest_columns')) {
	choosology_ensure_digest_columns();
}
$digestNotify = strtolower(trim((string) ($adv['digest_notify'] ?? 'off')));
if (!in_array($digestNotify, array('off', 'daily', 'weekly'), true)) {
	$digestNotify = 'off';
}
$iconPreviewUrl = ($picVal !== '' && ctype_digit($picVal)) ? getPicUrl((int) $picVal, true) : '';
$bgPreviewUrl = $bgpicVal > 0 ? getPicUrl($bgpicVal, true) : '';
$checked = static function (bool $on): string {
	return $on ? ' checked' : '';
};
$selected = static function (bool $on): string {
	return $on ? ' selected' : '';
};
$descMax = 275;
?>
<div class="labpanel labpanel--settings" id="advsettings_panel" data-saved-avail="<?php echo $h($avail); ?>" data-style-text="<?php echo $h($styleColor($adv['textstyle'] ?? '')); ?>" data-style-choice="<?php echo $h($styleColor($adv['linkstyle'] ?? '')); ?>">
<div class="labpanel-head">
	<div class="labpanel-head-text">
		<p class="labpanel-eyebrow"><?php echo th('editor.settings.eyebrow', array('id' => (int) $advid)); ?></p>
		<h2 class="labpanel-title" id="advsettings_title"><?php echo th('editor.settings.title'); ?></h2>
	</div>
	<button type="button" class="labpanel-close" id="as_close" aria-label="<?php echo ta('editor.settings.close_label'); ?>">&times;</button>
</div>

<form id="advsettingsform" class="labpanel-body advsettings-form" onsubmit="return false;" aria-labelledby="advsettings_title" novalidate>
	<input type="hidden" id="as_advid" value="<?php echo (int) $advid; ?>" />

	<section class="labpanel-section labpanel-section--teal advsettings-basics">
		<h3 class="labpanel-section-title"><span class="labpanel-step">01</span> <?php echo th('editor.settings.basics'); ?></h3>
		<div class="labpanel-grid">
			<div class="labpanel-field">
				<label class="labpanel-label" for="as_title"><?php echo th('editor.settings.title_label'); ?> <span class="labpanel-req"><?php echo th('editor.settings.required'); ?></span></label>
				<input type="text" id="as_title" maxlength="255" class="labpanel-input labpanel-input--big" value="<?php echo $h($plain($adv['title'] ?? '')); ?>" aria-describedby="as_title_error" required />
				<p class="labpanel-error" id="as_title_error" hidden></p>
			</div>
			<div class="labpanel-field">
				<label class="labpanel-label" for="as_begin"><?php echo th('editor.settings.begin'); ?></label>
				<select id="as_begin" class="labpanel-input" aria-describedby="as_begin_hint as_begin_error">
					<option value=""><?php echo th('editor.settings.begin_none'); ?></option>
					<?php foreach ($screens as $sc) {
						$sid = (int) ($sc['id'] ?? 0);
						$sname = trim($plain($sc['name'] ?? ''));
						echo '<option value="' . $sid . '"' . $selected($beginVal !== '' && (string) $sid === $beginVal) . '>'
							. th('editor.settings.screen_option', array('name' => $sname !== '' ? $sname : t('editor.screen.untitled_target'), 'id' => $sid)) . '</option>';
					} ?>
				</select>
				<p class="labpanel-hint" id="as_begin_hint"><?php echo th('editor.settings.begin_hint'); ?></p>
				<p class="labpanel-error" id="as_begin_error" hidden></p>
			</div>
			<div class="labpanel-field labpanel-field--wide">
				<label class="labpanel-label" for="as_description"><?php echo th('editor.settings.description'); ?> <span class="labpanel-count" id="as_description_count" aria-live="polite"></span></label>
				<textarea id="as_description" maxlength="<?php echo $descMax; ?>" rows="3" class="labpanel-input" data-max="<?php echo $descMax; ?>"><?php echo $h($plain($adv['description'] ?? '')); ?></textarea>
				<p class="labpanel-hint"><?php echo th('editor.settings.description_hint'); ?></p>
			</div>
			<div class="labpanel-field labpanel-field--wide">
				<label class="labpanel-label" for="as_tags_input"><?php echo th('editor.settings.tags'); ?></label>
				<div class="adv-tags-field" id="as_tags_field">
					<div class="adv-tags-pills" id="as_tags_pills" aria-live="polite"></div>
					<input type="text" id="as_tags_input" class="labpanel-input adv-tags-input" maxlength="50" autocomplete="off" placeholder="<?php echo ta('editor.settings.tags_placeholder'); ?>" aria-describedby="as_tags_hint" />
					<input type="hidden" id="as_tags" value="<?php echo $h($plain($adv['tags'] ?? '')); ?>" />
				</div>
				<p class="labpanel-hint" id="as_tags_hint"><?php echo th('editor.settings.tags_hint'); ?></p>
			</div>
		</div>
	</section>

	<section class="labpanel-section labpanel-section--blue advsettings-publishing">
		<h3 class="labpanel-section-title"><span class="labpanel-step">02</span> <?php echo th('editor.settings.publishing'); ?></h3>
		<fieldset class="labpanel-fieldset">
			<legend class="labpanel-label"><?php echo th('editor.settings.who'); ?></legend>
			<div class="adv-avail-rail">
				<label class="adv-avail-option adv-avail-option--none">
					<input type="radio" name="as_avail" value="none" class="adv-avail-input"<?php echo $checked($avail === 'none'); ?> />
					<span class="adv-avail-name"><?php echo th('editor.settings.avail_none'); ?></span>
					<span class="adv-avail-hint"><?php echo th('editor.settings.avail_none_hint'); ?></span>
				</label>
				<label class="adv-avail-option adv-avail-option--private">
					<input type="radio" name="as_avail" value="private" class="adv-avail-input"<?php echo $checked($avail === 'private'); ?> />
					<span class="adv-avail-name"><?php echo th('editor.settings.avail_private'); ?></span>
					<span class="adv-avail-hint"><?php echo th('editor.settings.avail_private_hint'); ?></span>
				</label>
				<label class="adv-avail-option adv-avail-option--public">
					<input type="radio" name="as_avail" value="public" class="adv-avail-input"<?php echo $checked($avail === 'public' || $avail === 'restricted'); ?> />
					<span class="adv-avail-name"><?php echo th('editor.settings.avail_public'); ?></span>
					<span class="adv-avail-hint"><?php echo th('editor.settings.avail_public_hint'); ?></span>
				</label>
			</div>
		</fieldset>
		<input type="hidden" id="as_was_restricted" value="<?php echo $avail === 'restricted' ? '1' : '0'; ?>">
		<p class="labpanel-note" id="as_publish_note" hidden></p>
		<?php if ($avail === 'restricted') { ?>
		<p class="labpanel-note"><?php echo th('editor.settings.restricted_note'); ?></p>
		<?php } ?>
		<?php if ($reviewStatus === 'pending') { ?>
		<p class="labpanel-note"><?php echo th($reviewHold ? 'editor.settings.review_held' : 'editor.settings.review_queued'); ?></p>
		<?php } ?>

		<div class="labpanel-field">
			<span class="labpanel-label" id="as_reading_label"><?php echo th('editor.settings.reading'); ?></span>
			<label class="labpanel-check"><input type="checkbox" id="as_choice_blind" aria-describedby="as_choice_blind_hint"<?php echo $checked(choosology_choice_blind_on($adv)); ?>> <?php echo th('editor.settings.blind'); ?></label>
			<p class="labpanel-hint" id="as_choice_blind_hint"><?php echo th('editor.settings.blind_hint'); ?></p>
		</div>

		<fieldset class="labpanel-fieldset labpanel-field">
			<legend class="labpanel-label"><?php echo th('editor.settings.flags'); ?></legend>
			<div class="labpanel-checks">
				<label class="labpanel-check"><input type="checkbox" id="as_flag_mature"<?php echo $checked(in_array('mature', $contentFlags, true)); ?>> <?php echo th('editor.settings.flag_mature'); ?></label>
				<label class="labpanel-check"><input type="checkbox" id="as_flag_sensitive"<?php echo $checked(in_array('sensitive', $contentFlags, true)); ?>> <?php echo th('editor.settings.flag_sensitive'); ?></label>
			</div>
			<p class="labpanel-hint"><?php echo th('editor.settings.flags_hint'); ?></p>
		</fieldset>

		<div class="labpanel-field">
			<label class="labpanel-label" for="as_digest_notify"><?php echo th('editor.settings.digest'); ?></label>
			<select id="as_digest_notify" class="labpanel-input" aria-describedby="as_digest_hint">
				<option value="off"<?php echo $selected($digestNotify === 'off'); ?>><?php echo th('editor.settings.digest_off'); ?></option>
				<option value="daily"<?php echo $selected($digestNotify === 'daily'); ?>><?php echo th('editor.settings.digest_daily'); ?></option>
				<option value="weekly"<?php echo $selected($digestNotify === 'weekly'); ?>><?php echo th('editor.settings.digest_weekly'); ?></option>
			</select>
			<p class="labpanel-hint" id="as_digest_hint"><?php echo th('editor.settings.digest_hint'); ?></p>
		</div>
	</section>

	<section class="labpanel-section labpanel-section--purple advsettings-look">
		<h3 class="labpanel-section-title"><span class="labpanel-step">03</span> <?php echo th('editor.settings.look'); ?></h3>

		<div class="advsettings-livepreview" id="as_livepreview_root">
			<p class="labpanel-label" id="as_livepreview_label"><?php echo th('editor.settings.preview'); ?></p>
			<div class="advsettings-livepreview-page" id="as_livepreview_chrome" aria-labelledby="as_livepreview_label">
				<div class="advsettings-livepreview-panel" id="as_livepreview_panel">
					<p class="advsettings-livepreview-text" id="as_livepreview_text"><?php echo th('editor.settings.preview_text'); ?></p>
				</div>
				<div class="advsettings-livepreview-panel advsettings-livepreview-choices" id="as_livepreview_choices">
					<span class="advsettings-livepreview-choice" id="as_livepreview_link"><?php echo th('editor.settings.preview_choice'); ?></span>
				</div>
			</div>
		</div>

		<div class="labpanel-grid labpanel-grid--media">
			<?php foreach (array(
				array('pic', t('editor.settings.icon'), t('editor.settings.icon_empty'), $iconPreviewUrl, $picVal, t('editor.settings.icon_hint')),
				array('bgpic', t('editor.settings.bg'), t('editor.settings.bg_empty'), $bgPreviewUrl, (string) $bgpicVal, t('editor.settings.bg_hint')),
			) as $m) {
				list($key, $label, $emptyLabel, $url, $val, $hint) = $m;
				$hasImg = $url !== ''; ?>
			<div class="labpanel-field adv-media" data-media="<?php echo $key; ?>">
				<span class="labpanel-label" id="as_<?php echo $key; ?>_legend"><?php echo $h($label); ?></span>
				<input type="hidden" id="as_<?php echo $key; ?>" value="<?php echo $h($val); ?>" />
				<div class="adv-media-row">
					<button type="button" class="adv-media-thumb<?php echo $hasImg ? '' : ' is-empty'; ?>" id="as_<?php echo $key; ?>_slot" data-media-pick="<?php echo $key; ?>" aria-labelledby="as_<?php echo $key; ?>_legend as_<?php echo $key; ?>_change">
						<?php if ($hasImg) { ?>
						<img id="as_<?php echo $key; ?>_preview" src="<?php echo $h($url); ?>" alt="" />
						<?php } else { ?>
						<span id="as_<?php echo $key; ?>_preview"><?php echo $h($emptyLabel); ?></span>
						<?php } ?>
					</button>
					<div class="adv-media-actions">
						<button type="button" class="labpanel-btn labpanel-btn--small" id="as_<?php echo $key; ?>_change" data-media-pick="<?php echo $key; ?>"><?php echo th('editor.settings.choose'); ?></button>
						<button type="button" class="labpanel-btn labpanel-btn--small labpanel-btn--quiet" id="as_<?php echo $key; ?>_clear"<?php echo $hasImg ? '' : ' hidden'; ?>><?php echo th('editor.settings.remove'); ?></button>
					</div>
				</div>
				<p class="labpanel-hint"><?php echo $h($hint); ?></p>
				<?php if ($key === 'pic') { ?>
				<p class="labpanel-warn" id="as_pic_aspect_warn" hidden role="status"></p>
				<?php } ?>
			</div>
			<?php } ?>
		</div>

		<div class="labpanel-grid labpanel-grid--colors">
			<div class="labpanel-field">
				<label class="labpanel-label" for="as_bg"><?php echo th('editor.settings.color_page'); ?></label>
				<input type="text" id="as_bg" class="labpanel-input adv-color" value="<?php echo $h($colors['bg']); ?>" />
			</div>
			<div class="labpanel-field">
				<label class="labpanel-label" for="as_box"><?php echo th('editor.settings.color_panel'); ?></label>
				<input type="text" id="as_box" class="labpanel-input adv-color" value="<?php echo $h($colors['box']); ?>" />
			</div>
			<div class="labpanel-field">
				<label class="labpanel-label" for="as_border"><?php echo th('editor.settings.color_border'); ?></label>
				<input type="text" id="as_border" class="labpanel-input adv-color" value="<?php echo $h($colors['border']); ?>" />
			</div>
			<div class="labpanel-field">
				<label class="labpanel-label" for="as_borderwidth"><?php echo th('editor.settings.border_width'); ?></label>
				<select id="as_borderwidth" class="labpanel-input">
					<?php
					/* 0-10 px; an older, wider border stays selectable until it is changed. */
					$widths = range(0, CHOOSOLOGY_BORDER_WIDTH_CHOICES);
					if ($borderwidth > CHOOSOLOGY_BORDER_WIDTH_CHOICES) {
						$widths[] = $borderwidth;
					}
					foreach ($widths as $w) {
						echo '<option value="' . $w . '"' . $selected($w === $borderwidth) . '>' . ($w === 0 ? th('editor.settings.border_none') : th('editor.settings.border_px', array('n' => $w))) . '</option>';
					} ?>
				</select>
			</div>
			<div class="labpanel-field adv-autocolor">
				<label class="labpanel-label" for="as_textcolor"><?php echo th('editor.settings.color_text'); ?></label>
				<input type="text" id="as_textcolor" class="labpanel-input adv-color" value="<?php echo $h($colors['textcolor']); ?>" />
				<label class="labpanel-check labpanel-check--small"><input type="checkbox" id="as_use_auto_text"<?php echo $checked($colors['textcolor'] === ''); ?> /> <?php echo th('editor.settings.automatic'); ?></label>
			</div>
			<div class="labpanel-field adv-autocolor">
				<label class="labpanel-label" for="as_linkcolor"><?php echo th('editor.settings.color_choice'); ?></label>
				<input type="text" id="as_linkcolor" class="labpanel-input adv-color" value="<?php echo $h($colors['linkcolor']); ?>" />
				<label class="labpanel-check labpanel-check--small"><input type="checkbox" id="as_use_auto_link"<?php echo $checked($colors['linkcolor'] === ''); ?> /> <?php echo th('editor.settings.automatic'); ?></label>
			</div>
		</div>
		<p class="labpanel-hint labpanel-hint--block"><?php echo th('editor.settings.automatic_hint'); ?></p>

		<div class="labpanel-field">
			<label class="labpanel-label" for="as_font"><?php echo th('editor.settings.font'); ?></label>
			<select id="as_font" class="labpanel-input" aria-describedby="as_font_hint">
				<?php foreach (choosology_font_catalog_grouped() as $groupLabel => $groupFonts) {
					if ($groupFonts === array()) {
						continue;
					}
					echo '<optgroup label="' . $h($groupLabel) . '">';
					foreach ($groupFonts as $fkey => $fmeta) {
						echo '<option value="' . $h($fkey) . '" data-stack="' . $h($fmeta['stack']) . '"' . $selected($fkey === $defaultFontKey) . '>' . $h($fmeta['label']) . '</option>';
					}
					echo '</optgroup>';
				} ?>
			</select>
			<p class="labpanel-hint" id="as_font_hint"><?php echo th('editor.settings.font_hint'); ?></p>
		</div>
	</section>
</form>

<div class="labpanel-body pubcheck" id="as_check" role="alertdialog" aria-labelledby="as_check_title" aria-describedby="as_check_intro" hidden></div>

<div class="labpanel-foot">
	<span class="labpanel-status" id="as_status" role="status" aria-live="polite"></span>
	<div class="labpanel-actions">
		<button type="button" class="labpanel-btn" id="as_cancel"><?php echo th('common.cancel'); ?></button>
		<button type="button" class="labpanel-btn labpanel-btn--primary" id="as_save"><?php echo th('editor.settings.save'); ?></button>
	</div>
</div>
</div>
