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

use flick\java\protocol\PacketDecodeException;
use flick\java\protocol\VarInt;
use function strlen;
use function substr;
use function zlib_decode;
use function zlib_encode;
use const ZLIB_ENCODING_DEFLATE;

/**
 * Framing, compression and encryption of one Java connection. Lives in the network thread.
 */
final class JavaConnection
{
	/** The client never sends a frame bigger than 2^21 - 1, it has to fit in a 3 byte VarInt. */
	public const MAX_FRAME_SIZE = 2097151;
	/** Same limit as vanilla servers for decompressed packets. */
	public const MAX_PACKET_SIZE = 8388608;

	private string $input = '';
	private string $output = '';
	private int $compressionThreshold = -1;
	private ?Cfb8Cipher $cipher = null;
	public bool $closing = false;

	public function __construct(
		public readonly \Socket $socket,
		public readonly int $id
	) {}

	public function setCompressionThreshold(int $threshold) : void
	{
		$this->compressionThreshold = $threshold;
	}

	public function enableEncryption(string $key) : void
	{
		$this->cipher = new Cfb8Cipher($key);
	}

	/**
	 * Takes bytes from the socket and returns every packet that is complete now.
	 *
	 * @return string[]
	 * @throws PacketDecodeException
	 */
	public function receive(string $bytes) : array
	{
		$this->input .= $this->cipher !== null ? $this->cipher->decrypt($bytes) : $bytes;

		$packets = [];
		$offset = 0;
		$available = strlen($this->input);
		while ($offset < $available) {
			$start = $offset;
			$length = VarInt::read($this->input, $offset);
			if ($length === null) {
				$offset = $start;
				break;
			}
			if ($length <= 0 || $length > self::MAX_FRAME_SIZE) {
				throw new PacketDecodeException("Bad frame length $length");
			}
			if ($available - $offset < $length) {
				$offset = $start;
				break;
			}
			$packets[] = $this->unwrap(substr($this->input, $offset, $length));
			$offset += $length;
		}
		$this->input = substr($this->input, $offset);

		return $packets;
	}

	/**
	 * @throws PacketDecodeException
	 */
	private function unwrap(string $frame) : string
	{
		if ($this->compressionThreshold < 0) {
			return $frame;
		}
		$offset = 0;
		$size = VarInt::read($frame, $offset);
		if ($size === null) {
			throw new PacketDecodeException('Missing data length');
		}
		if ($size === 0) {
			return substr($frame, $offset);
		}
		if ($size < $this->compressionThreshold || $size > self::MAX_PACKET_SIZE) {
			throw new PacketDecodeException("Bad compressed size $size");
		}
		$data = @zlib_decode(substr($frame, $offset), $size);
		if ($data === false || strlen($data) !== $size) {
			throw new PacketDecodeException('Bad compressed data');
		}

		return $data;
	}

	public function queue(string $packet) : void
	{
		if ($this->compressionThreshold >= 0) {
			$packet = strlen($packet) >= $this->compressionThreshold
				? VarInt::write(strlen($packet)) . zlib_encode($packet, ZLIB_ENCODING_DEFLATE)
				: "\x00" . $packet;
		}
		$frame = VarInt::write(strlen($packet)) . $packet;
		$this->output .= $this->cipher !== null ? $this->cipher->encrypt($frame) : $frame;
	}

	public function hasOutput() : bool
	{
		return $this->output !== '';
	}

	public function getOutput() : string
	{
		return $this->output;
	}

	public function consumeOutput(int $length) : void
	{
		$this->output = substr($this->output, $length);
	}
}
