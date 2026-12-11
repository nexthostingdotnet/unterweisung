<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Command;

use OCA\Unterweisung\AppInfo\Application;
use OCA\Unterweisung\Service\Entfernen as EntfernenDienst;
use OCP\App\IAppManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ unterweisung:entfernen --bestaetigen (--nachweis=<datei.zip> | --ohne-nachweis) – auf Wunsch das Nachweis-Paket
 * sichern, dann alle Daten der App löschen und die App deaktivieren. Einziger Weg, Daten zu löschen: Deaktivieren und
 * Deinstallieren lassen sie stehen.
 *
 * @psalm-api
 */
class Entfernen extends Command {
	public function __construct(
		private EntfernenDienst $entfernen,
		private IAppManager $apps,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this->setName('unterweisung:entfernen')
			->setDescription('Optionally save the evidence export, then delete all data of the app (contents, confirmations, documents, settings) and disable it')
			->addOption('bestaetigen', null, InputOption::VALUE_NONE, 'Really delete')
			->addOption('nachweis', null, InputOption::VALUE_REQUIRED, 'Write the evidence export (ZIP) to this new file on the server first')
			->addOption('ohne-nachweis', null, InputOption::VALUE_NONE, 'Delete without saving the evidence export');
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$pfad = $input->getOption('nachweis');
		$ohne = $input->getOption('ohne-nachweis') === true;
		if ($input->getOption('bestaetigen') !== true || (!is_string($pfad) && !$ohne) || (is_string($pfad) && $ohne)) {
			$output->writeln('Deletes all contents, versions, confirmations, links, anchors, copied documents and settings of the app, then disables it.');
			$output->writeln('Disabling also removes the licence key from this Nextcloud; it stays in your customer account.');
			$output->writeln('Confirmations are evidence: save the evidence export first with --nachweis=/path/new-file.zip, or delete without it with --ohne-nachweis.');
			$output->writeln('<error>Nothing changed. Run: occ unterweisung:entfernen --bestaetigen --nachweis=/path/new-file.zip</error>');
			return 1;
		}
		if (is_string($pfad) && !$this->entfernen->datenDa()) {
			$output->writeln('No confirmations left to export (an earlier run already deleted them); removing the rest.');
		} elseif (is_string($pfad)) {
			try {
				$bytes = $this->entfernen->nachweisSichern($pfad);
				$output->writeln('Evidence export saved: ' . $pfad . ' (' . $bytes . ' bytes)');
			} catch (\RuntimeException $e) {
				$output->writeln('<error>Evidence export failed, nothing deleted: ' . $e->getMessage() . '</error>');
				return 1;
			}
		}
		$this->entfernen->alles(static function (string $text, bool $fehler) use ($output): void {
			$output->writeln($fehler ? '<error>' . $text . '</error>' : $text);
		});
		$this->apps->disableApp(Application::APP_ID);
		$output->writeln('App disabled. Remove the app files with: occ app:remove ' . Application::APP_ID);
		return 0;
	}
}
