<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

/** @var array<string, mixed> $_ */
/** @var \OCP\IL10N $l */
$l = $_['l'];
print_unescaped($this->inc('oeffentlich/_kopf'));
?>
	<h1><?php p($l->t('Participation not possible')); ?></h1>
	<?php if ($_['grund'] === 'abgelaufen'): ?>
		<p><?php p($l->t('This link has expired. Please ask the person who sent it to you for a new one.')); ?></p>
	<?php elseif ($_['grund'] === 'voll'): ?>
		<p><?php p($l->t('The maximum number of participants for this link has been reached. Please ask the person who sent it to you for a new one.')); ?></p>
	<?php elseif ($_['grund'] === 'aus'): ?>
		<p><?php p($l->t('This link has been switched off. Please ask the person who sent it to you.')); ?></p>
	<?php else: ?>
		<p><?php p($l->t('Participation by link is not available at the moment. Please try again later or ask the person who sent you the link.')); ?></p>
	<?php endif; ?>
<?php print_unescaped($this->inc('oeffentlich/_fuss'));
