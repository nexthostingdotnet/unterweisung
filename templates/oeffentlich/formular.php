<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

use OCA\Unterweisung\Service\Daten;

/** @var array<string, mixed> $_ */
/** @var \OCP\IL10N $l */
$l = $_['l'];
/** @var array{id: int, version: int, hash: string, veroeffentlicht: int, sprache: string, sprachen: list<string>, inhalt: array{titel: string, einleitung: string, abschnitte: list<array{titel: string, text: string}>, quiz: list<array{frage: string, antworten: list<string>, mehrfach: bool}>}, datei: array{name: string, mime: string, groesse: int}|null, paket: array{version: string, stand: string, norm: list<string>}|null, quiz_mindest: int} $a */
$a = $_['ansicht'];
/** @var array<string, mixed> $e */
$e = $_['eingabe'];
$fehler = is_string($e['fehler'] ?? null) ? $e['fehler'] : null;
/** @var list<int> $falsch */
$falsch = is_array($e['falsch'] ?? null) ? $e['falsch'] : [];
$alt = is_array($e['antworten'] ?? null) ? $e['antworten'] : [];
$quiz = $a['inhalt']['quiz'];
$gewaehlt = static function (int $frage, int $antwort) use ($alt): bool {
	$x = $alt[$frage] ?? ($alt[(string)$frage] ?? []);
	foreach (is_array($x) ? $x : [$x] as $w) {
		if (is_string($w) && $w === (string)$antwort) {
			return true;
		}
	}
	return false;
};
// Absätze und Aufzählungen wie in der App (src/texte.ts, bloecke); nur Text, nie HTML
$bloecke = static function (string $text): void {
	foreach (Daten::bloecke($text) as $b) {
		if ($b['art'] === 'absatz') {
			echo '<p class="uw-text">';
			p($b['text']);
			echo '</p>';
			continue;
		}
		echo '<ul class="uw-liste">';
		foreach ($b['punkte'] as $punkt) {
			echo '<li>';
			p($punkt);
			echo '</li>';
		}
		echo '</ul>';
	}
};
$meldungen = [
	'marke' => $l->t('The form has expired. Please check your entries and send it again.'),
	'doppelt' => $l->t('This form has already been sent. If you want to confirm again, please reload the page.'),
	'drossel' => $l->t('Too many confirmations via this link right now. Please try again in a few minutes.'),
	'gleichzeitig' => $l->t('Many people are confirming at the same moment. Please send the form again.'),
	'name' => $l->t('Please enter your name (at least 2 letters) and answer all required fields.'),
	'gelesen' => $l->t('Please confirm that you have read and understood the content.'),
	'neue_fassung' => $l->t('The content has just been updated. Please read the new version and confirm again.'),
	'eingabe' => $l->t('Some entries could not be processed. Please check them and send the form again.'),
];
print_unescaped($this->inc('oeffentlich/_kopf'));
?>
	<article class="uw-artikel">
		<h1><?php p($a['inhalt']['titel']); ?></h1>
		<p class="uw-leise">
			<?php p($l->t('Version %1$s, published %2$s', [(string)$a['version'], (string)$_['veroeffentlicht']])); ?>
			<?php if ($a['paket'] !== null): ?>
				· <?php p($l->t('As of')); ?> <?php p((string)$_['paket_stand']); ?>
				<?php if ($a['paket']['norm'] !== []): ?>
					· <?php p($l->t('References: %s', [implode(', ', $a['paket']['norm'])])); ?>
				<?php endif; ?>
			<?php endif; ?>
		</p>
		<?php if ($a['inhalt']['einleitung'] !== ''): ?>
			<div class="uw-einleitung"><?php $bloecke($a['inhalt']['einleitung']); ?></div>
		<?php endif; ?>
		<?php if ($_['dokument'] !== null && $a['datei'] !== null): ?>
			<p class="uw-dokument">
				<a href="<?php p((string)$_['dokument']); ?>" rel="noreferrer" target="_blank"><?php p($l->t('Open document: %s', [$a['datei']['name']])); ?></a>
				<span class="uw-leise">(<?php p(\OCP\Util::humanFileSize($a['datei']['groesse'])); ?>)</span>
			</p>
		<?php endif; ?>
		<?php foreach ($a['inhalt']['abschnitte'] as $abschnitt): ?>
			<section class="uw-abschnitt">
				<?php if ($abschnitt['titel'] !== ''): ?>
					<h2><?php p($abschnitt['titel']); ?></h2>
				<?php endif; ?>
				<?php $bloecke($abschnitt['text']); ?>
			</section>
		<?php endforeach; ?>
	</article>

	<form id="formular" class="uw-formular" method="post" action="<?php p((string)$_['aktion']); ?>">
		<h2><?php p($quiz === [] ? $l->t('Confirm') : $l->t('Questions and confirmation')); ?></h2>
		<?php if ($fehler === 'quiz'): ?>
			<div class="uw-meldung uw-meldung--fehler" role="alert">
				<?php p($l->t('%1$s of %2$s answers are correct. At least %3$s %% are needed. Please read the marked questions again and correct your answers.', [(string)($e['richtig'] ?? 0), (string)($e['gesamt'] ?? 0), (string)$a['quiz_mindest']])); ?>
			</div>
		<?php elseif ($fehler !== null && isset($meldungen[$fehler])): ?>
			<div class="uw-meldung uw-meldung--fehler" role="alert"><?php p($meldungen[$fehler]); ?></div>
		<?php endif; ?>

		<input type="hidden" name="marke" value="<?php p((string)$_['marke']); ?>">
		<input type="hidden" name="version" value="<?php p((string)$a['version']); ?>">
		<input type="hidden" name="hash" value="<?php p($a['hash']); ?>">
		<input type="hidden" name="sprache" value="<?php p($a['sprache']); ?>">
		<div class="uw-falle" aria-hidden="true" hidden>
			<label for="uw-kontrolle">Leave empty / Nicht ausfüllen</label>
			<input type="text" id="uw-kontrolle" name="kontrolle" tabindex="-1" autocomplete="off" value="">
		</div>

		<?php foreach ($quiz as $i => $q): ?>
			<fieldset class="uw-frage<?php if (in_array($i, $falsch, true)): ?> uw-frage--falsch<?php endif; ?>">
				<legend>
					<span class="uw-frage__nr"><?php p((string)($i + 1)); ?>.</span> <?php p($q['frage']); ?>
					<?php if ($q['mehrfach']): ?><span class="uw-leise"> (<?php p($l->t('several answers are correct')); ?>)</span><?php endif; ?>
				</legend>
				<?php if (in_array($i, $falsch, true)): ?>
					<p class="uw-frage__hinweis"><?php p($l->t('This answer is not correct yet.')); ?></p>
				<?php endif; ?>
				<?php foreach ($q['antworten'] as $j => $antwort): ?>
					<label class="uw-wahl">
						<input type="<?php p($q['mehrfach'] ? 'checkbox' : 'radio'); ?>" name="antwort[<?php p((string)$i); ?>][]" value="<?php p((string)$j); ?>"<?php if ($gewaehlt($i, $j)): ?> checked<?php endif; ?>>
						<span><?php p($antwort); ?></span>
					</label>
				<?php endforeach; ?>
			</fieldset>
		<?php endforeach; ?>

		<div class="uw-feld">
			<label for="uw-name"><?php p($l->t('Your full name')); ?></label>
			<input type="text" id="uw-name" name="name" required minlength="2" maxlength="100" autocomplete="name" value="<?php p(is_string($e['name'] ?? null) ? $e['name'] : ''); ?>">
		</div>
		<?php if ($_['zusatz_frage'] !== null): ?>
			<div class="uw-feld">
				<label for="uw-zusatz"><?php p((string)$_['zusatz_frage']); ?></label>
				<input type="text" id="uw-zusatz" name="zusatz" required maxlength="100" value="<?php p(is_string($e['zusatz'] ?? null) ? $e['zusatz'] : ''); ?>">
			</div>
		<?php endif; ?>
		<label class="uw-wahl uw-gelesen">
			<input type="checkbox" name="gelesen" value="1" required<?php if (($e['gelesen'] ?? false) === true): ?> checked<?php endif; ?>>
			<span><?php p($l->t('I have read and understood the content.')); ?></span>
		</label>
		<button type="submit" class="uw-knopf"><?php p($l->t('Confirm')); ?></button>
	</form>
<?php print_unescaped($this->inc('oeffentlich/_fuss'));
