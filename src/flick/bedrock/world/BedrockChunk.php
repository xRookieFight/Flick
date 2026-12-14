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
 * A decoded LevelChunkPacket payload. Sections are indexed from the bottom of the dimension.
 */
final class BedrockChunk
{
	/**
	 * @param array<int, PalettedStorage[]>  $blocks block layers per section, missing sections are air
	 * @param array<int, PalettedStorage>    $biomes
	 */
	public function __construct(
		public readonly array $blocks,
		public readonly array $biomes
	) {
	}
}
