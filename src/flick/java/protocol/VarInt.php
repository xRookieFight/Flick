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

namespace flick\java\protocol;

use function chr;
use function ord;
use function strlen;

/**
 * Java VarInts are plain LEB128 of the two's complement value, no zigzag.
 * Kept free of other classes since the network thread uses it for framing.
 */
final class VarInt
{
	public static function write(int $value) : string
	{
		$value &= 0xffffffff;
		$out = '';
		do {
			$byte = $value & 0x7f;
			$value >>= 7;
			$out .= chr($value !== 0 ? $byte | 0x80 : $byte);
		} while ($value !== 0);

		return $out;
	}

	/**
	 * Returns null if the buffer ends before the number does.
	 *
	 * @throws PacketDecodeException
	 */
	public static function read(string $buffer, int &$offset) : ?int
	{
		$value = 0;
		$length = strlen($buffer);
		for ($shift = 0; $shift < 35; $shift += 7) {
			if ($offset >= $length) {
				return null;
			}
			$byte = ord($buffer[$offset++]);
			$value |= ($byte & 0x7f) << $shift;
			if (($byte & 0x80) === 0) {
				return $value >= 0x80000000 ? $value - 0x100000000 : $value;
			}
		}

		throw new PacketDecodeException('VarInt is too big');
	}

	public static function writeLong(int $value) : string
	{
		$out = '';
		for ($i = 0; $i < 10; ++$i) {
			$byte = $value & 0x7f;
			// logical shift, PHP has no >>>
			$value = ($value >> 7) & 0x01ffffffffffffff;
			if ($value === 0) {
				return $out . chr($byte);
			}
			$out .= chr($byte | 0x80);
		}

		return $out;
	}

	/**
	 * @throws PacketDecodeException
	 */
	public static function readLong(string $buffer, int &$offset) : int
	{
		$value = 0;
		$length = strlen($buffer);
		for ($shift = 0; $shift < 70; $shift += 7) {
			if ($offset >= $length) {
				throw new PacketDecodeException('Unexpected end of VarLong');
			}
			$byte = ord($buffer[$offset++]);
			$value |= ($byte & 0x7f) << $shift;
			if (($byte & 0x80) === 0) {
				return $value;
			}
		}

		throw new PacketDecodeException('VarLong is too big');
	}
}
