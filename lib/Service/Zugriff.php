<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Service;

use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Wer darf was. Verwalter = Nextcloud-Admins und Mitglieder der eingestellten Verwaltergruppen: Inhalte anlegen,
 * zuweisen, Stand und Export sehen. Teilnehmer = jedes Konto: sieht nur Inhalte, die einer seiner Gruppen
 * zugewiesen und veröffentlicht sind.
 */
class Zugriff {
	public function __construct(
		private IUserSession $session,
		private IGroupManager $gruppen,
		private IUserManager $nutzer,
		private Konfig $konfig,
	) {
	}

	/** @throws Fehler 404 ohne Anmeldung */
	public function uid(): string {
		$uid = $this->session->getUser()?->getUID() ?? '';
		if ($uid === '') {
			throw Fehler::nichtGefunden();
		}
		return $uid;
	}

	public function anzeigename(): string {
		$u = $this->session->getUser();
		return $u === null ? '' : $u->getDisplayName();
	}

	public function istVerwalter(string $uid): bool {
		if ($this->gruppen->isAdmin($uid)) {
			return true;
		}
		foreach ($this->konfig->verwalterGruppen() as $g) {
			if ($this->gruppen->isInGroup($uid, $g)) {
				return true;
			}
		}
		return false;
	}

	public function istAdmin(string $uid): bool {
		return $this->gruppen->isAdmin($uid);
	}

	/** @return list<string> UIDs der Nextcloud-Admins (höchstens $grenze), etwa als Rückfall für Benachrichtigungen */
	public function admins(int $grenze = 20): array {
		$g = $this->gruppen->get('admin');
		if ($g === null) {
			return [];
		}
		$aktiv = array_filter($g->getUsers(), static fn (IUser $u): bool => $u->isEnabled());
		return array_slice(array_values(array_map(static fn (IUser $u): string => $u->getUID(), $aktiv)), 0, $grenze);
	}

	/** Konto gibt es und es ist nicht gesperrt */
	public function aktiv(string $uid): bool {
		return $this->nutzer->get($uid)?->isEnabled() === true;
	}

	/** @throws Fehler 403, wenn die angemeldete Person nicht verwalten darf */
	public function verwalter(): string {
		$uid = $this->uid();
		if (!$this->istVerwalter($uid)) {
			throw Fehler::verboten();
		}
		return $uid;
	}

	/** @return list<string> Gruppen-IDs der Person */
	public function gruppenVon(string $uid): array {
		$u = $this->nutzer->get($uid);
		return $u === null ? [] : array_map('strval', $this->gruppen->getUserGroupIds($u));
	}
}
