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

namespace flick\java\network;

use function openssl_decrypt;
use function openssl_encrypt;
use function substr;
use const OPENSSL_RAW_DATA;

/**
 * AES/CFB8 as Java uses it, one stream per direction and the shared secret doubles as the IV.
 * CFB8 feeds back the ciphertext, so the next IV is simply the last 16 bytes of it.
 */
final class Cfb8Cipher
{
	private string $encryptIv;
	private string $decryptIv;

	public function __construct(private readonly string $key)
	{
		$this->encryptIv = $key;
		$this->decryptIv = $key;
	}

	public function encrypt(string $data) : string
	{
		if ($data === '') {
			return '';
		}
		$result = openssl_encrypt($data, 'aes-128-cfb8', $this->key, OPENSSL_RAW_DATA, $this->encryptIv);
		if ($result === false) {
			throw new \RuntimeException('Encryption failed');
		}
		$this->encryptIv = substr($this->encryptIv . $result, -16);

		return $result;
	}

	public function decrypt(string $data) : string
	{
		if ($data === '') {
			return '';
		}
		$result = openssl_decrypt($data, 'aes-128-cfb8', $this->key, OPENSSL_RAW_DATA, $this->decryptIv);
		if ($result === false) {
			throw new \RuntimeException('Decryption failed');
		}
		$this->decryptIv = substr($this->decryptIv . $data, -16);

		return $result;
	}
}
