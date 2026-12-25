<?php
/**
 * What the publish check looks for before asking an author about a content label
 * (lib/label-check.php). A match only raises the question; it never labels a story.
 *
 * Label id => patterns, matched as whole words in any case. Keep to phrases that are nearly
 * always about the subject: a question about nothing teaches authors to skip the questions.
 * {self} and {own} stand for "myself / yourself / ..." and "my / your / ...".
 */
return array(
	'violence' => array(
		'disembowel\w*', 'decapitat\w*', 'eviscerat\w*', 'entrails', '(?<!\bAl\x20)gore', '(?:mutilat|dismember)\w*',
		'severed (?:head|hand|arm|leg|limb|finger)s?', 'guts (?:spill|splat|pour)\w*',
		'blood (?:spurt|gush|spray|splatter)\w*', 'pool of (?:{own} )?(?:own )?blood', 'brains? (?:splatter|spill)\w*',
	),
	'sexual_violence' => array(
		'rap(?:e|es|ed|ing|ist|ists)', 'molest(?:s|ed|ing|er|ation)?', 'sexual(?:ly)? (?:assault|abus)\w*',
		'forc(?:e|es|ed|ing) (?:himself|herself|themselves) (?:on|upon|onto)',
	),
	'abuse' => array(
		'abusive (?:husband|wife|partner|father|mother|parents?|boyfriend|girlfriend|relationship|step(?:father|mother))',
		'domestic (?:violence|abuse)',
		'(?:father|mother|husband|wife|boyfriend|girlfriend|step(?:father|mother)|dad|mom) (?:beats|beat|abuses|abused) (?:me|you|her|him|them)',
	),
	'child_harm' => array(
		'child abuse', 'dead (?:child|children|baby|babies|kids?|toddler|infant)',
		'(?:kill|kills|killed|killing|murder|murders|murdered|drown|drowned|strangle|strangled) (?:(?:the|a|an|{own}|that|this) )?(?:child|children|baby|babies|infant|toddler|little (?:girl|boy))',
	),
	'animal_harm' => array(
		'animal (?:abuse|cruelty)', 'dead (?:dog|cat|horse|puppy|kitten)',
		'(?:kill|kills|killed|killing|shoot|shot|stab|stabbed|kick|kicked|torture|tortured|slaughter|slaughtered) (?:(?:the|a|{own}|that|this) )?(?:dog|puppy|cat|kitten|horse|pony|rabbit|bunny)s?',
	),
	'suicide' => array(
		'suicid(?:e|es|al)', '(?:kill|kills|killed|killing|hang|hangs|hanged|hung|shoot|shoots|shot|drown|drowns|drowned) {self}',
		'(?:take|takes|took|taking|end|ends|ended|ending) {own} own (?:life|lives)', 'slit(?:s|ting)? {own} (?:own )?wrists?',
	),
	'self_harm' => array(
		'self[- ]?(?:harm|injur|mutilat)\w*', '(?:cut|cuts|cutting) {self}(?! (?:off|free|out|loose|a|an|some|down|short|shaving))',
	),
	'eating' => array(
		'anorexi[ac]\w*', 'bulimi[ac]\w*', 'eating disorders?', 'binge[- ]eating',
		'(?:starve|starves|starved|starving) {self}', 'make {self} (?:throw up|vomit|sick)',
	),
	'addiction' => array(
		'(?:drug|heroin|cocaine|meth|crack) addict\w*', 'junkies?', 'alcoholism', 'alcoholics?(?! (?:drinks?|beverages?|cider|content))',
		'overdos(?:e|es|ed|ing)', 'heroin', 'cocaine', '(?:crystal )?meth',
	),
	'body_horror' => array(
		'body horror', 'scalpels?', 'amputat\w*', 'maggots?', 'flesh (?:melt|peel|rot)\w*', 'lobotom\w*', 'vivisect\w*',
	),
	'pregnancy_loss' => array('miscarr(?:y|ied|iage|iages|ies)', 'stillb(?:orn|irths?)', 'abortions?', 'lost the baby'),
	'sexual' => array('(?:have|has|had|having) sex', '(?:make|makes|made|making) love', 'sexual intercourse'),
	/* Two or more of these ask about "explicit" (lib/label-check.php); one alone asks about "sexual". */
	'explicit' => array(
		'(?:blow|hand|rim) ?jobs?', 'masturbat\w*', 'orgasm\w*', 'ejaculat\w*', 'clitoris', 'cunnilingus', 'fellatio',
		'(?:his|your|my|hard|erect|throbbing) (?:cock|dick|penis|erection)', '(?:her|your|my|wet|tight) (?:pussy|vagina|cunt)',
		'(?:fuck|fucks|fucked|fucking) (?:her|him|me|you) (?:hard|harder|deep|deeper|from behind|slowly|senseless)',
	),
	/* Only read in a story with explicit words: someone's age or school year under 18. */
	'minor' => array(
		'(?:1[0-7]|ten|eleven|twelve|thirteen|fourteen|fifteen|sixteen|seventeen)[- ]years?[- ]olds?',
		'(?:am|are|is|was|were|i\'m|you\'re|he\'s|she\'s|they\'re|turned|turning|only|just|age|aged) (?:only |just |about |almost |nearly )?(?:1[0-7]|ten|eleven|twelve|thirteen|fourteen|fifteen|sixteen|seventeen)(?![\d:.,\']*\d)(?! (?:minutes?|hours?|days?|weeks?|months?|years? (?!old)|seconds?|miles?|feet|foot|inch(?:es)?|dollars?|bucks|cents?|percent|people|other|of|more|times|o\'clock|am|pm|pounds?|steps?|yards?|meters?|metres?))',
		'under ?age(?:d)?', '(?:sixth|seventh|eighth|ninth|tenth|eleventh) grader?s?', '(?:middle|junior high|elementary) school(?:ers?|girls?|boys?)?', 'school ?(?:girl|boy)s?', 'preteens?', 'jailbait',
	),
);
