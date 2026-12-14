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

namespace flick\bedrock\world;

/**
 * 16x16x16 values as a palette plus indices in Bedrock order, (x << 8) | (z << 4) | y.
 */
final class PalettedStorage
{
	public const SIZE = 4096;

	/**
	 * @param int[]      $palette
	 * @param int[]|null $indices null when the palette has a single entry
	 */
	public function __construct(
		public readonly array $palette,
		public readonly ?array $indices
	) {
	}

	public static function index(int $x, int $y, int $z) : int
	{
		return ($x << 8) | ($z << 4) | $y;
	}

	public function get(int $x, int $y, int $z) : int
	{
		return $this->palette[$this->indices === null ? 0 : $this->indices[($x << 8) | ($z << 4) | $y]];
	}
}
