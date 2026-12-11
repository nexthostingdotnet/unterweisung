<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

/** @var array<string, mixed> $_ */
/** @var \OCP\IL10N $l */
$l = $_['l'];
print_unescaped($this->inc('oeffentlich/_kopf'));
?>
	<div class="uw-meldung uw-meldung--ok" role="status">
		<h1><?php p($l->t('Confirmation recorded')); ?></h1>
		<p><?php p($l->t('Thank you. Your confirmation has been recorded.')); ?></p>
	</div>
	<dl class="uw-quittung">
		<dt><?php p($l->t('Content')); ?></dt>
		<dd><?php p((string)$_['inhalt_titel']); ?> (<?php p($l->t('version %s', [(string)$_['version']])); ?>)</dd>
		<dt><?php p($l->t('Name')); ?></dt>
		<dd><?php p((string)$_['name']); ?></dd>
		<?php if ($_['zusatz_frage'] !== null && $_['zusatz'] !== null && $_['zusatz'] !== ''): ?>
		<dt><?php p((string)$_['zusatz_frage']); ?></dt>
		<dd><?php p((string)$_['zusatz']); ?></dd>
		<?php endif; ?>
		<dt><?php p($l->t('Confirmed at')); ?></dt>
		<dd><?php p((string)$_['zeit']); ?></dd>
		<?php if ((int)$_['gesamt'] > 0): ?>
		<dt><?php p($l->t('Quiz')); ?></dt>
		<dd><?php p($l->t('%1$s of %2$s correct', [(string)$_['richtig'], (string)$_['gesamt']])); ?></dd>
		<?php endif; ?>
		<dt><?php p($l->t('Check value')); ?></dt>
		<dd><code><?php p((string)$_['pruefwert']); ?></code></dd>
	</dl>
	<p class="uw-leise"><?php p($l->t('You can save or print this page as your receipt. You can close this window now.')); ?></p>
<?php print_unescaped($this->inc('oeffentlich/_fuss'));
