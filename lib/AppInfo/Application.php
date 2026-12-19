<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\AppInfo;

use OCA\Unterweisung\Diagnose\AppDiagnose;
use OCA\Unterweisung\Lizenz\DiagnoseQuelle;
use OCA\Unterweisung\Lizenz\FunktionenQuelle;
use OCA\Unterweisung\Lizenz\HinweisQuelle;
use OCA\Unterweisung\Lizenz\InhaltQuelle;
use OCA\Unterweisung\Lizenz\Notifier;
use OCA\Unterweisung\Lizenz\PlusMiddleware;
use OCA\Unterweisung\Middleware\FehlerMiddleware;
use OCA\Unterweisung\Notification\Hinweise;
use OCA\Unterweisung\Plus\Funktionen;
use OCA\Unterweisung\Plus\Hinweise as KartenHinweise;
use OCA\Unterweisung\Plus\PaketQuelle;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/** @psalm-api */
class Application extends App implements IBootstrap {
	public const APP_ID = 'unterweisung';

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);
	}

	#[\Override]
	public function register(IRegistrationContext $context): void {
		// Lizenzpaket (lib/Lizenz, erzeugt aus pakete/lizenz): Plus-Funktionen der App und Benachrichtigungen
		$context->registerServiceAlias(FunktionenQuelle::class, Funktionen::class);
		$context->registerServiceAlias(HinweisQuelle::class, KartenHinweise::class);
		// Diagnosebericht und anonyme Nutzungsstatistik (Opt-in): Beitrag der App
		$context->registerServiceAlias(DiagnoseQuelle::class, AppDiagnose::class);
		$context->registerServiceAlias(InhaltQuelle::class, PaketQuelle::class);
		$context->registerNotifierService(Notifier::class);
		$context->registerNotifierService(Hinweise::class);
		// setzt #[Plus('…')] an Controller-Methoden serverseitig durch (403 {"fehler":"plus_noetig"})
		$context->registerMiddleware(PlusMiddleware::class);
		// fachliche Fehler als JSON, auf öffentlichen Seiten als neutrale Seite
		$context->registerMiddleware(FehlerMiddleware::class);
	}

	#[\Override]
	public function boot(IBootContext $context): void {
	}
}
