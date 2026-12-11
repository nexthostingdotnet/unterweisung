<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

/** @var array<string, mixed> $_ */
/** @var \OCP\IL10N $l */
$l = $_['l'];
print_unescaped($this->inc('oeffentlich/_kopf'));
?>
	<h1><?php p($l->t('Page not available')); ?></h1>
	<p><?php p($l->t('This page does not exist or cannot be shown right now. Please check the address or try again later.')); ?></p>
<?php print_unescaped($this->inc('oeffentlich/_fuss'));
