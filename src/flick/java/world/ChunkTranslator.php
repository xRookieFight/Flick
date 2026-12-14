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

namespace flick\java\world;

use flick\bedrock\world\BedrockChunkReader;
use flick\bedrock\world\ChunkDecodeException;
use flick\bedrock\world\PalettedStorage;
use flick\java\mapping\BiomeMapper;
use flick\java\mapping\BlockMapper;
use flick\java\protocol\JavaProtocol;
use flick\java\protocol\PacketWriter;
use flick\java\protocol\VarInt;
use flick\java\session\JavaRegistries;
use function array_count_values;
use function array_fill;
use function array_flip;
use function array_unique;
use function array_values;
use function chr;
use function count;
use function intdiv;
use function max;
use function pack;
use function str_repeat;

/**
 * Turns Bedrock LevelChunk payloads into Java LEVEL_CHUNK_WITH_LIGHT packets.
 */
final class ChunkTranslator
{
	/** [min section, section count] per Bedrock dimension id, on both editions */
	private const BEDROCK_BOUNDS = [0 => [-4, 24], 1 => [0, 8], 2 => [0, 16]];
	private const JAVA_BOUNDS = [0 => [-4, 24], 1 => [0, 16], 2 => [0, 16]];

	private const HEIGHTMAP_WORLD_SURFACE = 1;
	private const HEIGHTMAP_MOTION_BLOCKING = 4;

	private const BIOME_SIZE = 64;

	/** @var array<int, int> */
	private array $states = [];
	/** @var array<int, int> */
	private array $biomeIds = [];
	private int $javaAir;
	private int $blockDirectBits;
	private int $biomeDirectBits;
	private string $fullLight;

	public function __construct(
		private readonly BlockMapper $blocks,
		private readonly BiomeMapper $biomes,
		private readonly JavaRegistries $registries,
		private readonly bool $hashedIds
	) {
		$this->javaAir = $blocks->getJavaAir();
		$this->blockDirectBits = self::bitsFor($blocks->getJavaStateCount());
		$this->biomeDirectBits = self::bitsFor($registries->getBiomeCount());
		$this->fullLight = str_repeat("\xff", 2048);
	}

	public static function getJavaBounds(int $dimension) : array
	{
		return self::JAVA_BOUNDS[$dimension] ?? self::JAVA_BOUNDS[0];
	}

	/**
	 * @throws ChunkDecodeException
	 */
	public function translate(int $chunkX, int $chunkZ, int $dimension, int $subChunkCount, string $payload) : string
	{
		[$bedrockMin, $bedrockCount] = self::BEDROCK_BOUNDS[$dimension] ?? self::BEDROCK_BOUNDS[0];
		[$javaMin, $javaCount] = self::getJavaBounds($dimension);
		$chunk = BedrockChunkReader::read($payload, $subChunkCount, $bedrockMin, $bedrockCount);
		$offset = $javaMin - $bedrockMin;

		$worldSurface = array_fill(0, 256, 0);
		$motionBlocking = array_fill(0, 256, 0);
		$sections = [];
		for ($section = $javaCount - 1; $section >= 0; --$section) {
			$layers = $chunk->blocks[$section + $offset] ?? null;
			$biomes = $chunk->biomes[$section + $offset] ?? $chunk->biomes[count($chunk->biomes) - 1] ?? null;
			$sections[$section] = $this->writeSection($layers[0] ?? null, $biomes, $section, $worldSurface, $motionBlocking);
		}

		$data = '';
		for ($section = 0; $section < $javaCount; ++$section) {
			$data .= $sections[$section];
		}

		$heightBits = self::bitsFor($javaCount * 16 + 1);
		$lightSections = $javaCount + 2;
		$lightMask = pack('J', (1 << $lightSections) - 1);
		$writer = (new PacketWriter(JavaProtocol::PLAY_C_LEVEL_CHUNK_WITH_LIGHT))
			->int($chunkX)
			->int($chunkZ)
			->varInt(2)
			->varInt(self::HEIGHTMAP_WORLD_SURFACE)
			->put(self::longArray($worldSurface, $heightBits, true))
			->varInt(self::HEIGHTMAP_MOTION_BLOCKING)
			->put(self::longArray($motionBlocking, $heightBits, true))
			->byteArray($data)
			->varInt(0)
			->varInt(1)->put($lightMask)
			->varInt(0)
			->varInt(0)
			->varInt(1)->put($lightMask)
			->varInt($lightSections);
		for ($i = 0; $i < $lightSections; ++$i) {
			$writer->byteArray($this->fullLight);
		}

		return $writer->varInt(0)->getData();
	}

	/**
	 * Sections are written top down so the heightmaps only look at the highest blocks.
	 *
	 * @param int[] $worldSurface
	 * @param int[] $motionBlocking
	 */
	private function writeSection(?PalettedStorage $blocks, ?PalettedStorage $biomes, int $section, array &$worldSurface, array &$motionBlocking) : string
	{
		$biomeData = $this->writeBiomes($biomes);
		if ($blocks === null) {
			return pack('nn', 0, 0) . self::singleValue($this->javaAir) . $biomeData;
		}

		$mapped = [];
		$solid = [];
		$blocking = [];
		foreach ($blocks->palette as $i => $bedrockState) {
			$state = $mapped[$i] = $this->toJavaState($bedrockState);
			$solid[$i] = !$this->blocks->isAir($state);
			$blocking[$i] = $this->blocks->isMotionBlocking($state);
		}

		$counts = $blocks->indices === null ? [0 => PalettedStorage::SIZE] : array_count_values($blocks->indices);
		$nonAir = 0;
		$fluids = 0;
		foreach ($counts as $i => $count) {
			if ($solid[$i]) {
				$nonAir += $count;
			}
			if ($this->blocks->hasFluid($mapped[$i])) {
				$fluids += $count;
			}
		}

		$this->updateHeightmaps($blocks, $solid, $blocking, $section, $worldSurface, $motionBlocking);

		$palette = array_values(array_unique($mapped));
		if (count($palette) === 1) {
			return pack('nn', $nonAir, $fluids) . self::singleValue($palette[0]) . $biomeData;
		}

		$paletteIndex = array_flip($palette);
		$remap = [];
		foreach ($mapped as $i => $state) {
			$remap[$i] = $paletteIndex[$state];
		}
		$bits = max(4, self::bitsFor(count($palette)));
		$direct = $bits > 8;
		if ($direct) {
			$bits = $this->blockDirectBits;
			$remap = $mapped;
		}

		$indices = $blocks->indices;
		$values = array_fill(0, PalettedStorage::SIZE, 0);
		for ($x = 0; $x < 16; ++$x) {
			for ($z = 0; $z < 16; ++$z) {
				$bedrock = ($x << 8) | ($z << 4);
				$java = ($z << 4) | $x;
				for ($y = 0; $y < 16; ++$y) {
					$values[($y << 8) | $java] = $remap[$indices[$bedrock | $y]];
				}
			}
		}

		$header = pack('nn', $nonAir, $fluids) . chr($bits);
		if (!$direct) {
			$header .= VarInt::write(count($palette));
			foreach ($palette as $state) {
				$header .= VarInt::write($state);
			}
		}

		return $header . self::longArray($values, $bits, false) . $biomeData;
	}

	/**
	 * @param bool[] $solid
	 * @param bool[] $blocking
	 * @param int[] $worldSurface
	 * @param int[] $motionBlocking
	 */
	private function updateHeightmaps(PalettedStorage $blocks, array $solid, array $blocking, int $section, array &$worldSurface, array &$motionBlocking) : void
	{
		$base = $section << 4;
		$indices = $blocks->indices;
		for ($column = 0; $column < 256; ++$column) {
			if ($motionBlocking[$column] !== 0) {
				continue;
			}
			$x = $column & 0xf;
			$z = $column >> 4;
			$start = ($x << 8) | ($z << 4);
			for ($y = 15; $y >= 0; --$y) {
				$i = $indices === null ? 0 : $indices[$start | $y];
				if (!$solid[$i]) {
					continue;
				}
				if ($worldSurface[$column] === 0) {
					$worldSurface[$column] = $base + $y + 1;
				}
				if ($blocking[$i]) {
					$motionBlocking[$column] = $base + $y + 1;
					break;
				}
			}
		}
	}

	private function writeBiomes(?PalettedStorage $biomes) : string
	{
		if ($biomes === null) {
			return self::singleValue($this->registries->getBiomeId('minecraft:plains'));
		}
		if ($biomes->indices === null) {
			return self::singleValue($this->toJavaBiome($biomes->palette[0]));
		}

		$values = [];
		$palette = [];
		for ($y = 0; $y < 4; ++$y) {
			for ($z = 0; $z < 4; ++$z) {
				for ($x = 0; $x < 4; ++$x) {
					$id = $this->toJavaBiome($biomes->get($x << 2, $y << 2, $z << 2));
					$values[] = $id;
					$palette[$id] ??= count($palette);
				}
			}
		}
		if (count($palette) === 1) {
			return self::singleValue($values[0]);
		}

		$bits = max(1, self::bitsFor(count($palette)));
		if ($bits > 3) {
			return chr($this->biomeDirectBits) . self::longArray($values, $this->biomeDirectBits, false);
		}
		$out = chr($bits) . VarInt::write(count($palette));
		foreach ($palette as $id => $_) {
			$out .= VarInt::write($id);
		}
		foreach ($values as $i => $id) {
			$values[$i] = $palette[$id];
		}

		return $out . self::longArray($values, $bits, false);
	}

	private function toJavaState(int $bedrockState) : int
	{
		return $this->states[$bedrockState] ??= $this->hashedIds ? $this->blocks->toJavaByHash($bedrockState) : $this->blocks->toJavaByRuntimeId($bedrockState);
	}

	private function toJavaBiome(int $bedrockBiome) : int
	{
		return $this->biomeIds[$bedrockBiome] ??= $this->registries->getBiomeId($this->biomes->toJavaName($bedrockBiome));
	}

	private static function singleValue(int $value) : string
	{
		return "\x00" . VarInt::write($value);
	}

	/**
	 * Values never span two longs. Paletted containers have a fixed length, heightmaps are prefixed.
	 *
	 * @param int[] $values
	 */
	private static function longArray(array $values, int $bits, bool $prefixed) : string
	{
		$perLong = intdiv(64, $bits);
		$longs = intdiv(count($values) + $perLong - 1, $perLong);
		$out = $prefixed ? VarInt::write($longs) : '';
		$mask = (1 << $bits) - 1;
		$i = 0;
		$total = count($values);
		for ($l = 0; $l < $longs; ++$l) {
			$long = 0;
			for ($shift = 0, $end = $perLong * $bits; $shift < $end && $i < $total; $shift += $bits) {
				$long |= ($values[$i++] & $mask) << $shift;
			}
			$out .= pack('J', $long);
		}

		return $out;
	}

	private static function bitsFor(int $count) : int
	{
		$bits = 0;
		while ((1 << $bits) < $count) {
			++$bits;
		}

		return $bits;
	}
}
