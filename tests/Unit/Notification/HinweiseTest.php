<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Unterweisung\Tests\Unit\Notification;

use OCA\Unterweisung\Notification\Hinweise;
use OCA\Unterweisung\Service\LinkDienst;
use OCA\Unterweisung\Service\StatusDienst;
use OCA\Unterweisung\Service\Zugriff;
use OCP\IDateTimeFormatter;
use OCP\IDateTimeZone;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;

class HinweiseTest extends TestCase {
	/** Die Frist erscheint im Datumsformat der Sprache der Person, nicht als ISO-Datum. */
	public function testFristInLokalemDatumsformat(): void {
		$frist = 1_798_156_800; // 2026-12-25
		$zone = new \DateTimeZone('Europe/Berlin');

		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(static fn (string $text, array $teile = []): string => vsprintf($text, $teile));
		$fabrik = $this->createMock(IFactory::class);
		$fabrik->expects($this->once())->method('get')->with('unterweisung', 'de')->willReturn($l);

		$formatierer = $this->createMock(IDateTimeFormatter::class);
		$formatierer->expects($this->once())->method('formatDate')->with($frist, 'medium', $zone, $l)->willReturn('25.12.2026');
		$zeitzone = $this->createMock(IDateTimeZone::class);
		$zeitzone->method('getTimeZone')->with($frist, 'anna')->willReturn($zone);

		$status = $this->createMock(StatusDienst::class);
		$status->method('von')->willReturn(['status' => 'offen', 'titel' => 'Passwörter', 'frist_bis' => $frist]);
		$zugriff = $this->createMock(Zugriff::class);
		$zugriff->method('gruppenVon')->willReturn([]);
		$url = $this->createMock(IURLGenerator::class);
		$url->method('linkToRouteAbsolute')->willReturn('https://cloud.example/apps/unterweisung/');
		$url->method('getAbsoluteURL')->willReturn('https://cloud.example/icon.svg');

		$n = $this->createMock(INotification::class);
		$n->method('getApp')->willReturn('unterweisung');
		$n->method('getObjectType')->willReturn('inhalt');
		$n->method('getObjectId')->willReturn('7');
		$n->method('getSubject')->willReturn('faellig');
		$n->method('getUser')->willReturn('anna');
		$n->expects($this->once())->method('setParsedMessage')->with('Due by 25.12.2026');

		$hinweise = new Hinweise($fabrik, $url, $status, $zugriff, $this->createMock(LinkDienst::class), $formatierer, $zeitzone);
		$hinweise->prepare($n, 'de');
	}
}
