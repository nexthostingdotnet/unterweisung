<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

/** @var array<string, mixed> $_ */
/** @var \OCP\IL10N $l */
$l = $_['l'];
$namen = ['de' => 'Deutsch', 'de_DE' => 'Deutsch (Sie)', 'en' => 'English', 'pl' => 'Polski', 'fr' => 'Français', 'it' => 'Italiano', 'es' => 'Español', 'nl' => 'Nederlands', 'da' => 'Dansk'];
/** @var list<string> $sprachen */
$sprachen = $_['sprachen'];
?>
<!DOCTYPE html>
<html lang="<?php p(str_replace('_', '-', (string)$_['sprache'])); ?>">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow, noarchive">
	<meta name="referrer" content="no-referrer">
	<meta name="color-scheme" content="light dark">
	<title><?php p((string)$_['titel_seite']); ?> – <?php p((string)$_['organisation']); ?></title>
	<link rel="stylesheet" href="<?php p((string)$_['css']); ?>">
</head>
<body>
<a class="uw-skip" href="#inhalt"><?php p($l->t('Skip to content')); ?></a>
<header class="uw-kopf">
	<div class="uw-kopf__innen">
		<span class="uw-kopf__name"><?php p((string)$_['organisation']); ?></span>
		<?php if (count($sprachen) > 1): ?>
		<nav class="uw-sprachen" aria-label="<?php p($l->t('Language')); ?>">
			<ul>
			<?php foreach ($sprachen as $s): ?>
				<li><a href="?sprache=<?php p($s); ?>" lang="<?php p(str_replace('_', '-', $s)); ?>"<?php if ($s === $_['sprache']): ?> aria-current="true"<?php endif; ?>><?php p($namen[$s] ?? $s); ?></a></li>
			<?php endforeach; ?>
			</ul>
		</nav>
		<?php endif; ?>
	</div>
</header>
<main id="inhalt" class="uw-inhalt" tabindex="-1">
