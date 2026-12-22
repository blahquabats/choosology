<?php
/**
 * How the site reads the profanity list in lib/wordlists/profanity-en.json.
 *
 * The list itself stays as published; this file holds every local decision, so
 * tuning the check means editing only this file. Ids are the list's own "id"s.
 */

return array(
	/* Entries below this severity (1 mild .. 4 severe) are ignored: damn, hell, crap, bloody... */
	'min_severity' => 2,

	/* Mild in the list, but slurs all the same. */
	'keep' => array('jap', 'kraut', 'wog'),

	/*
	 * Never warn about these. Everyday words and phrases, names, places and
	 * flowers; words for who somebody is; and grim subjects a story may be about,
	 * which want a content warning rather than a language check.
	 */
	'ignore' => array(
		/* identity words, not slurs */
		'bicon', 'cishet', 'enby', 'gaysian', 'transbian', 't-girl', 'twink', 'gay-sex', 'homoerotic', 'muscle-mary', 'gym-bunny',
		/* everyday words, food, games, characters */
		'pansy', 'poof', 'sissy', 'cissy', 'hermie', 'leso', 'finocchio', 'switch-hitter', 'ring-raider', 'crafty-butcher',
		'chicken-queen', 'grey-queen', 'bean-queen', 'potato-queen', 'brownie-royalty', 'donut-muncher', 'light-fedora', 'light-pants',
		'hajji', 'cheese-monkey', 'neonazi', 'swastika',
		'babeland', 'ball-kicking', 'bareback', 'bastinado', 'beaver-cleaver', 'bellesa', 'birdlock', 'boston-george', 'canadian-porch-swing',
		'clover-clamps', 'collaring', 'cornhole', 'dipsea', 'dirty-pillows', 'domination', 'donkey-punch', 'edgeplay', 'electro-play', 'figging',
		'fingering', 'fisting', 'girl-on-top', 'grope', 'hickory-switch', 'hot-carl', 'hot-richard', 'humping', 'impact-play', 'intercourse',
		'jelly-donut', 'knobbing', 'leather-restraint', 'leather-straight-jacket', 'lovemaking', 'mexican-pancake', 'milwaukee-blizzard',
		'nutten', 'octopussy', 'panties', 'pegging', 'pissing', 'playboy', 'pleasure-chest', 'ponyboy', 'ponygirl', 'ponyplay', 'quim',
		'santorum', 'scissoring', 'shrimping', 'skeet', 'skittles-harvest', 'snowballing', 'spunk', 'strappado', 'throating', 'topless',
		'violet-wand', 'wax-play', 'wrapping-men', 'xxx', 'alaskan-pipeline', 'nude', 'sex', 'cialis', 'viagra',
		/* "strap on your boots"; Latin (and living-cum-dining) "cum"; no worse than damn */
		'strap-on', 'cum', 'god-damn',
		/* subjects, not language */
		'rape', 'raping', 'date-rape', 'incest', 'paedophilia|pedophilia', 'rhabdophilia', 'necrophilia',
		/* old shock sites, all of them ordinary words */
		'blue-waffle', 'lemon-party', 'meatspin', 'mr-hands', 'zippocat', 'tubgirl', 'goatse', '1man1jar', '2girls1cup',
	),

	/* Category by the list's tags (first match wins); anything else is 'strong'. */
	'tag_category' => array('racial' => 'slur', 'lgbtq' => 'slur', 'sexual' => 'sexual'),
	'category' => array(
		'raghead' => 'slur', 'retard' => 'slur', 'spastic' => 'slur',
		'arse' => 'strong', 'cock' => 'strong', 'dick' => 'strong', 'jack-off' => 'strong', 'jerk-off' => 'strong', 'wank' => 'strong',
		'piss-pig' => 'strong',
	),

	/* Found inside longer words too (minus the exceptions); every other entry matches whole words only. */
	'inside_words' => array('fuck', 'shit', 'cunt', 'nigger', 'faggot'),
	/* More exceptions for those; * stands for the word itself. */
	'exceptions' => array(
		'nigger' => array('s*', 's*s', 's*ed', 's*ing'),
		/* Latin: dicunt, dicuntur */
		'cunt' => array('di*', 'di*ur'),
	),

	/* Not a match when the next word is one of these: "a chink in the armour", "cocks his head". */
	'unless_next' => array(
		'chink' => array('in', 'of'),
		'cock' => array('a', 'an', 'the', 'my', 'your', 'his', 'her', 'its', 'their', 'fight', 'crow', 'crows', 'crowed', 'crowing'),
		'pussy' => array('willow', 'willows', 'cat', 'cats', 'foot', 'footing'),
		'spic' => array('and'),
		'x-prick' => array('a', 'the', 'my', 'your', 'his', 'her', 'its', 'their', 'up', 'of'),
	),

	/* Also a first name: a capital letter ("Dick") is read as the name. */
	'names' => array('dick'),

	/* Missing from the list. Same "match" syntax: | between spellings, letter* for one or more. */
	'extra' => array(
		array('id' => 'x-asshat', 'match' => 'asshat|dumbass|dumb ass|jackass|smartass|smart ass', 'category' => 'strong'),
		array('id' => 'x-cocksucker', 'match' => 'cocksucker|cock sucker|cocksucking', 'category' => 'strong'),
		array('id' => 'x-dickhead', 'match' => 'dickhead|dick head', 'category' => 'strong'),
		array('id' => 'x-douchebag', 'match' => 'douche|douchebag|douche bag', 'category' => 'strong'),
		array('id' => 'x-prick', 'match' => 'prick', 'category' => 'strong'),
		array('id' => 'x-slut', 'match' => 'slut|slutty', 'category' => 'strong'),
		array('id' => 'x-gyppo', 'match' => 'gyppo|gippo', 'category' => 'slur'),
		array('id' => 'x-injun', 'match' => 'injun|redskin|squaw', 'category' => 'slur'),
		array('id' => 'x-mongoloid', 'match' => 'mongoloid', 'category' => 'slur'),
	),
);
