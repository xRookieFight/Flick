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

namespace flick\java\auth;

use pmmp\thread\Thread;
use pocketmine\snooze\SleeperHandlerEntry;
use function error_get_last;
use function file_get_contents;
use function http_build_query;
use function ini_get;
use function is_file;
use function openssl_get_cert_locations;
use function stream_context_create;
use const PHP_OS_FAMILY;

/**
 * Asks the session server whether the player really joined with this server id. One thread per login, logins are rare
 * enough for that.
 */
final class MojangAuthThread extends Thread
{
	private const URL = 'https://sessionserver.mojang.com/session/minecraft/hasJoined?';
	private const TIMEOUT_SECONDS = 10;
	private const CA_FILES = [
		'/etc/ssl/certs/ca-certificates.crt',
		'/etc/pki/tls/certs/ca-bundle.crt',
		'/etc/ssl/cert.pem',
		'/etc/ssl/ca-bundle.pem',
	];

	private ?string $response = null;
	private ?string $error = null;
	private bool $finished = false;

	public function __construct(
		private SleeperHandlerEntry $sleeperEntry,
		private string $username,
		private string $serverHash
	) {}

	public function isFinished() : bool
	{
		return $this->finished;
	}

	/**
	 * The profile JSON, or null if the player is not authenticated or the request failed.
	 */
	public function getResponse() : ?string
	{
		return $this->response;
	}

	public function getError() : ?string
	{
		return $this->error;
	}

	public function run() : void
	{
		$ssl = ['verify_peer' => true, 'verify_peer_name' => true];
		if (PHP_OS_FAMILY !== 'Windows' && (string) ini_get('openssl.cafile') === '' && !is_file(openssl_get_cert_locations()['default_cert_file'])) {
			foreach (self::CA_FILES as $file) {
				if (is_file($file)) {
					$ssl['cafile'] = $file;
					break;
				}
			}
		}

		$body = @file_get_contents(self::URL . http_build_query(['username' => $this->username, 'serverId' => $this->serverHash]), false, stream_context_create([
			'http' => ['timeout' => self::TIMEOUT_SECONDS, 'ignore_errors' => true],
			'ssl' => $ssl,
		]));
		if ($body === false) {
			$this->error = error_get_last()['message'] ?? 'Request failed';
		} elseif ($body !== '') {
			// 204 with no body means "not joined"
			$this->response = $body;
		}
		$this->finished = true;
		$this->sleeperEntry->createNotifier()->wakeupSleeper();
	}
}
