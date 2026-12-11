<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Inhalte, Zuweisungen, Bestätigungen (mit Hash-Kette), Links ohne Konto, Anker-Belege, Erinnerungen.
 * Alle Tabellen mit Primärschlüssel, Wahrheitswerte als smallint, Zeiten als Unix-Sekunden (bigint).
 *
 * @psalm-api
 */
class Version1000Date20261211000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if (!$schema->hasTable('uw_inhalt')) {
			$t = $schema->createTable('uw_inhalt');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('titel', Types::STRING, ['notnull' => true, 'length' => 200]);
			$t->addColumn('art', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'seite']);
			$t->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'entwurf']);
			// veröffentlichte Version (0 = nie veröffentlicht) und Entwurf (daten) getrennt: Bestätigungen gelten der
			// veröffentlichten Fassung, die als Schnappschuss in uw_fassung liegt
			$t->addColumn('version', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$t->addColumn('daten', Types::TEXT, ['notnull' => false]);
			$t->addColumn('wiederholung_monate', Types::INTEGER, ['notnull' => true, 'default' => 12]);
			$t->addColumn('frist_tage', Types::INTEGER, ['notnull' => true, 'default' => 14]);
			$t->addColumn('quiz_mindest', Types::INTEGER, ['notnull' => true, 'default' => 80]);
			$t->addColumn('paket_id', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('erstellt_von', Types::STRING, ['notnull' => true, 'length' => 64, 'default' => '']);
			$t->addColumn('erstellt', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('geaendert', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['status'], 'uw_inhalt_status');
		}

		if (!$schema->hasTable('uw_fassung')) {
			// unveränderliche Schnappschüsse jeder veröffentlichten Version (was genau bestätigt wurde)
			$t = $schema->createTable('uw_fassung');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('inhalt_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('version', Types::INTEGER, ['notnull' => true]);
			$t->addColumn('daten', Types::TEXT, ['notnull' => true]);
			$t->addColumn('hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('datei_name', Types::STRING, ['notnull' => false, 'length' => 200]);
			$t->addColumn('datei_mime', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('datei_hash', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('datei_groesse', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('paket_version', Types::STRING, ['notnull' => false, 'length' => 32]);
			$t->addColumn('veroeffentlicht', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('veroeffentlicht_von', Types::STRING, ['notnull' => true, 'length' => 64, 'default' => '']);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['inhalt_id', 'version'], 'uw_fassung_iv');
		}

		if (!$schema->hasTable('uw_zuweisung')) {
			$t = $schema->createTable('uw_zuweisung');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('inhalt_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('gruppe', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('erstellt', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['inhalt_id', 'gruppe'], 'uw_zuw_ig');
			$t->addIndex(['gruppe'], 'uw_zuw_g');
		}

		if (!$schema->hasTable('uw_bestaetigung')) {
			$t = $schema->createTable('uw_bestaetigung');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('seq', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('inhalt_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('version', Types::INTEGER, ['notnull' => true]);
			$t->addColumn('fassung_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('titel', Types::STRING, ['notnull' => true, 'length' => 200]);
			$t->addColumn('sprache', Types::STRING, ['notnull' => true, 'length' => 8]);
			$t->addColumn('art', Types::STRING, ['notnull' => true, 'length' => 8]);
			$t->addColumn('uid', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 128]);
			$t->addColumn('zusatz', Types::STRING, ['notnull' => false, 'length' => 128]);
			$t->addColumn('link_id', Types::BIGINT, ['notnull' => false]);
			// Hash der Formular-Marke (nur ohne Konto): dieselbe Absendung zählt nur einmal
			$t->addColumn('marke', Types::STRING, ['notnull' => false, 'length' => 64]);
			// Storno-Eintrag (art „storno“): seq des stornierten Eintrags (Teil der Kette). Ob ein Eintrag storniert ist,
			// ergibt sich nur daraus (eindeutiger Index: höchstens ein Storno je Eintrag), nie aus einem eigenen Kennzeichen.
			$t->addColumn('bezug', Types::BIGINT, ['notnull' => false]);
			// Name ohne Konto normalisiert (NFC, klein), für die Zählung aktiver Teilnehmender
			$t->addColumn('name_norm', Types::STRING, ['notnull' => false, 'length' => 128]);
			$t->addColumn('quiz_richtig', Types::INTEGER, ['notnull' => false]);
			$t->addColumn('quiz_gesamt', Types::INTEGER, ['notnull' => false]);
			$t->addColumn('zeit', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('vorher', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('kette', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['seq'], 'uw_best_seq');
			$t->addIndex(['inhalt_id', 'uid'], 'uw_best_iu');
			$t->addIndex(['zeit'], 'uw_best_zeit');
			$t->addIndex(['link_id', 'zeit'], 'uw_best_link');
			$t->addUniqueIndex(['marke'], 'uw_best_marke');
			$t->addUniqueIndex(['bezug'], 'uw_best_bezug');
			$t->addIndex(['art', 'zeit'], 'uw_best_art');
		}

		if (!$schema->hasTable('uw_link')) {
			$t = $schema->createTable('uw_link');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('inhalt_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('token_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('token_geheim', Types::TEXT, ['notnull' => true]);
			$t->addColumn('bezeichnung', Types::STRING, ['notnull' => true, 'length' => 100]);
			$t->addColumn('zusatz_frage', Types::STRING, ['notnull' => false, 'length' => 60]);
			$t->addColumn('gueltig_bis', Types::BIGINT, ['notnull' => false]);
			// Obergrenze je Link ist Pflicht (begrenzt den Schaden, wenn ein Link in falsche Hände gerät)
			$t->addColumn('max_teilnahmen', Types::INTEGER, ['notnull' => true, 'default' => 100]);
			$t->addColumn('teilnahmen', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$t->addColumn('aktiv', Types::SMALLINT, ['notnull' => true, 'default' => 1]);
			// Drossel je Link (Absendungen in 10 Minuten / je Tag), für Veranstaltungen anhebbar; gemeldet = Tag (Y-m-d)
			// der letzten Benachrichtigung, dass die Drossel gegriffen hat
			$t->addColumn('drossel_10min', Types::INTEGER, ['notnull' => true, 'default' => 30]);
			$t->addColumn('drossel_tag', Types::INTEGER, ['notnull' => true, 'default' => 200]);
			$t->addColumn('drossel_gemeldet', Types::STRING, ['notnull' => false, 'length' => 10]);
			$t->addColumn('erstellt_von', Types::STRING, ['notnull' => true, 'length' => 64, 'default' => '']);
			$t->addColumn('erstellt', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['token_hash'], 'uw_link_token');
			$t->addIndex(['inhalt_id'], 'uw_link_inhalt');
		}

		if (!$schema->hasTable('uw_anker')) {
			$t = $schema->createTable('uw_anker');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('tag', Types::STRING, ['notnull' => true, 'length' => 10]);
			$t->addColumn('seq', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('kopf_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('beleg', Types::TEXT, ['notnull' => true]);
			$t->addColumn('zeit', Types::BIGINT, ['notnull' => true]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['seq'], 'uw_anker_seq');
		}

		if (!$schema->hasTable('uw_erinnerung')) {
			$t = $schema->createTable('uw_erinnerung');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('inhalt_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('uid', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('faellig', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('stufe', Types::SMALLINT, ['notnull' => true, 'default' => 1]);
			$t->addColumn('zeit', Types::BIGINT, ['notnull' => true]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['inhalt_id', 'uid', 'faellig', 'stufe'], 'uw_erin_eind');
		}

		return $schema;
	}
}
