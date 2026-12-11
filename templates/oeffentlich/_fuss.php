<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

/** @var array<string, mixed> $_ */
/** @var \OCP\IL10N $l */
$l = $_['l'];
?>
</main>
<footer class="uw-fuss">
	<div class="uw-fuss__innen">
		<details class="uw-details">
			<summary><?php p($l->t('Privacy notice')); ?></summary>
			<p><?php p($l->t('When you confirm, %s stores your name, your answer to an additional question if one is asked, the time, the version of the content and your quiz result. This is used to document the briefing. Your IP address is not stored by this app, and no tracking cookies are set.', [(string)$_['organisation']])); ?></p>
		</details>
	</div>
</footer>
</body>
</html>
