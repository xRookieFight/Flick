<?php

/*
 * Flick, Java Edition support for AquaRelay
 * Copyright (C) 2026 xRookieFight
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 */

declare(strict_types=1);

namespace flick\java\skin;

use pmmp\thread\Thread;
use pocketmine\snooze\SleeperHandlerEntry;
use function file_get_contents;
use function ini_get;
use function is_file;
use function openssl_get_cert_locations;
use function stream_context_create;
use const PHP_OS_FAMILY;

/**
 * Looks up the skin GeyserMC uploaded to Mojang for an Xbox account. It only knows players who joined some Geyser
 * server before, everyone else gets an empty answer.
 */
final class GeyserSkinThread extends Thread
{
	private const URL = 'https://api.geysermc.org/v2/skin/';
	private const TIMEOUT_SECONDS = 10;
	private const CA_FILES = [
		'/etc/ssl/certs/ca-certificates.crt',
		'/etc/pki/tls/certs/ca-bundle.crt',
		'/etc/ssl/cert.pem',
		'/etc/ssl/ca-bundle.pem',
	];

	private ?string $response = null;
	private bool $finished = false;

	public function __construct(
		private SleeperHandlerEntry $sleeperEntry,
		private string $xuid
	) {}

	public function getXuid() : string
	{
		return $this->xuid;
	}

	public function isFinished() : bool
	{
		return $this->finished;
	}

	/**
	 * The JSON answer, or null when the request failed.
	 */
	public function getResponse() : ?string
	{
		return $this->response;
	}

	public function run() : void
	{
		// same lookup as the Mojang auth thread, threads start without our classes so it can't be shared
		$ssl = ['verify_peer' => true, 'verify_peer_name' => true];
		if (PHP_OS_FAMILY !== 'Windows' && (string) ini_get('openssl.cafile') === '' && !is_file(openssl_get_cert_locations()['default_cert_file'])) {
			foreach (self::CA_FILES as $file) {
				if (is_file($file)) {
					$ssl['cafile'] = $file;
					break;
				}
			}
		}

		$body = @file_get_contents(self::URL . $this->xuid, false, stream_context_create([
			'http' => ['timeout' => self::TIMEOUT_SECONDS, 'ignore_errors' => true],
			'ssl' => $ssl,
		]));
		$this->response = $body === false ? null : $body;
		$this->finished = true;
		$this->sleeperEntry->createNotifier()->wakeupSleeper();
	}
}
