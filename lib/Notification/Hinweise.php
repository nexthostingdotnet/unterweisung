<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Notification;

use OCA\Unterweisung\AppInfo\Application;
use OCA\Unterweisung\Db\Zeile;
use OCA\Unterweisung\Service\Fehler;
use OCA\Unterweisung\Service\LinkDienst;
use OCA\Unterweisung\Service\StatusDienst;
use OCA\Unterweisung\Service\Zugriff;
use OCP\IDateTimeFormatter;
use OCP\IDateTimeZone;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\AlreadyProcessedException;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

/**
 * Erinnerungen an fällige und überfällige Unterweisungen und die Meldung, dass die Drossel eines Links gegriffen hat.
 * Gespeichert ist nur die Nummer; Titel und Frist werden erst beim Anzeigen geholt. Ist die Unterweisung inzwischen
 * erledigt, nicht mehr zugewiesen oder archiviert (oder der Link weg, die Person nicht mehr verwaltend), wird die
 * Benachrichtigung gelöscht (AlreadyProcessedException).
 *
 * @psalm-api
 */
class Hinweise implements INotifier {
	public const OBJEKT = 'inhalt';
	public const OBJEKT_LINK = 'link';

	public function __construct(
		private IFactory $l10nFactory,
		private IURLGenerator $url,
		private StatusDienst $status,
		private Zugriff $zugriff,
		private LinkDienst $links,
		private IDateTimeFormatter $datum,
		private IDateTimeZone $zeitzone,
	) {
	}

	#[\Override]
	public function getID(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getName(): string {
		return $this->l10nFactory->get(Application::APP_ID)->t('Staff Briefings & Policies');
	}

	#[\Override]
	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID) {
			throw new UnknownNotificationException();
		}
		if ($notification->getObjectType() === self::OBJEKT_LINK && $notification->getSubject() === 'drossel') {
			return $this->drossel($notification, $languageCode);
		}
		if ($notification->getObjectType() !== self::OBJEKT || !in_array($notification->getSubject(), ['faellig', 'ueberfaellig'], true)) {
			throw new UnknownNotificationException();
		}
		$id = (int)$notification->getObjectId();
		$uid = $notification->getUser();
		$s = $id > 0 ? $this->status->von($id, $uid, $this->zugriff->gruppenVon($uid)) : null;
		if ($s === null || $s['status'] === 'erledigt') {
			throw new AlreadyProcessedException();
		}
		$l = $this->l10nFactory->get(Application::APP_ID, $languageCode);
		$titel = (string)$s['titel'];
		if ($s['status'] === 'ueberfaellig') {
			$notification->setParsedSubject($l->t('Overdue: please confirm "%s"', [$titel]));
		} else {
			$notification->setParsedSubject($l->t('Please read and confirm "%s"', [$titel]));
		}
		if (is_int($s['frist_bis'])) {
			$notification->setParsedMessage($l->t('Due by %s', [$this->datum->formatDate($s['frist_bis'], 'medium', $this->zeitzone->getTimeZone($s['frist_bis'], $uid), $l)]));
		}
		$notification->setLink($this->url->linkToRouteAbsolute(Application::APP_ID . '.seite.index') . '#/meine/' . $id);
		$notification->setIcon($this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, 'app-dark.svg')));
		return $notification;
	}

	/** Drossel eines Links hat gegriffen: nur an Verwaltende, nur solange der Link besteht. */
	private function drossel(INotification $notification, string $languageCode): INotification {
		$uid = $notification->getUser();
		try {
			$link = $this->links->zeile((int)$notification->getObjectId());
		} catch (Fehler) {
			throw new AlreadyProcessedException();
		}
		if (!$this->zugriff->istVerwalter($uid)) {
			throw new AlreadyProcessedException();
		}
		$l = $this->l10nFactory->get(Application::APP_ID, $languageCode);
		$notification->setParsedSubject($l->t('Link "%s" received more submissions than allowed', [Zeile::str($link, 'bezeichnung')]));
		$notification->setParsedMessage($l->t('Further submissions over this link are paused for a while. If the link was passed on, switch it off and cancel entries that are not genuine. For an event, raise the limits of the link.'));
		$notification->setLink($this->url->linkToRouteAbsolute(Application::APP_ID . '.seite.index') . '#/inhalte/' . Zeile::int($link, 'inhalt_id') . '/links');
		$notification->setIcon($this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, 'app-dark.svg')));
		return $notification;
	}
}
