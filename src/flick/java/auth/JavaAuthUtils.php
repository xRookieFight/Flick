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

use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use function base64_decode;
use function chr;
use function gmp_init;
use function gmp_neg;
use function gmp_strval;
use function gmp_sub;
use function hex2bin;
use function md5;
use function openssl_pkey_get_details;
use function openssl_pkey_new;
use function ord;
use function preg_replace;
use function sha1;
use function str_pad;
use const OPENSSL_KEYTYPE_RSA;

final class JavaAuthUtils
{
	/**
	 * Same as Java's UUID.nameUUIDFromBytes("OfflinePlayer:" + name), what vanilla servers use in offline mode.
	 */
	public static function offlineUuid(string $name) : UuidInterface
	{
		$hash = md5('OfflinePlayer:' . $name, true);
		$hash[6] = chr((ord($hash[6]) & 0x0f) | 0x30);
		$hash[8] = chr((ord($hash[8]) & 0x3f) | 0x80);

		return Uuid::fromBytes($hash);
	}

	/**
	 * The odd hash the session server wants: SHA1 read as a signed big integer, printed in hex.
	 */
	public static function serverHash(string $serverId, string $sharedSecret, string $publicKeyDer) : string
	{
		$digest = sha1($serverId . $sharedSecret . $publicKeyDer);
		$value = gmp_init($digest, 16);
		if ((ord(hex2bin($digest)[0]) & 0x80) !== 0) {
			$value = gmp_neg(gmp_sub(gmp_init(str_pad('1', 41, '0'), 16), $value));
		}

		return gmp_strval($value, 16);
	}

	/**
	 * @return array{\OpenSSLAsymmetricKey, string} the key and its public half as DER (X.509 SubjectPublicKeyInfo)
	 */
	public static function generateKeyPair() : array
	{
		$key = openssl_pkey_new(['private_key_bits' => 1024, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
		if ($key === false) {
			throw new \RuntimeException('Failed to generate the RSA key');
		}
		$details = openssl_pkey_get_details($key);
		if ($details === false) {
			throw new \RuntimeException('Failed to read the RSA key');
		}
		$der = base64_decode(preg_replace('/-----[^-]+-----|\s/', '', $details['key']) ?? '', true);
		if ($der === false) {
			throw new \RuntimeException('Failed to encode the RSA key');
		}

		return [$key, $der];
	}
}
