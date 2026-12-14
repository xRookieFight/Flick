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

use function array_fill;
use function in_array;
use function intdiv;
use function ord;
use function strlen;
use function substr;
use function unpack;

/**
 * Reads the network form of Bedrock chunks, the one PocketMine's ChunkSerializer writes.
 */
final class BedrockChunkReader
{
	private const VALID_BITS = [0, 1, 2, 3, 4, 5, 6, 8, 16];

	private int $offset = 0;

	private function __construct(private readonly string $buffer)
	{
	}

	/**
	 * @param int $minSection lowest section index of the dimension, -4 in the overworld
	 * @param int $sectionCount how many sections the dimension has, biomes are sent for all of them
	 */
	public static function read(string $payload, int $subChunkCount, int $minSection, int $sectionCount) : BedrockChunk
	{
		$reader = new self($payload);
		$blocks = [];
		for ($i = 0; $i < $subChunkCount; ++$i) {
			[$index, $layers] = $reader->readSubChunk($i);
			$section = $index === null ? $i : $index - $minSection;
			if ($section >= 0 && $section < $sectionCount) {
				$blocks[$section] = $layers;
			}
		}

		$biomes = [];
		$previous = null;
		for ($i = 0; $i < $sectionCount && $reader->offset < strlen($payload); ++$i) {
			$previous = $biomes[$i] = $reader->readStorage(true) ?? $previous ?? throw new ChunkDecodeException('First biome section copies the previous one');
		}

		return new BedrockChunk($blocks, $biomes);
	}

	/**
	 * @return array{0: int|null, 1: PalettedStorage[]}
	 */
	private function readSubChunk(int $position) : array
	{
		$version = $this->byte();
		$index = null;
		switch ($version) {
			case 1:
				return [null, [$this->readStorage(false)]];
			case 8:
				$count = $this->byte();
				break;
			case 9:
				$count = $this->byte();
				$index = $this->byte();
				if ($index > 127) {
					$index -= 256;
				}
				break;
			default:
				throw new ChunkDecodeException("Unsupported subchunk version $version at $position");
		}

		$layers = [];
		for ($layer = 0; $layer < $count; ++$layer) {
			$layers[] = $this->readStorage(false);
		}

		return [$index, $layers];
	}

	/**
	 * Returns null for the biome marker that repeats the section below.
	 */
	private function readStorage(bool $biomes) : ?PalettedStorage
	{
		$header = $this->byte();
		if ($biomes && $header === 0xff) {
			return null;
		}
		if (($header & 1) === 0) {
			throw new ChunkDecodeException('Persistent palettes are not used on the network');
		}
		$bits = $header >> 1;
		if (!in_array($bits, self::VALID_BITS, true)) {
			throw new ChunkDecodeException("Invalid palette size $bits");
		}
		if ($bits === 0) {
			return new PalettedStorage([$this->zigzagVarInt()], null);
		}

		$perWord = intdiv(32, $bits);
		$wordCount = intdiv(PalettedStorage::SIZE + $perWord - 1, $perWord);
		$words = unpack('V*', $this->bytes($wordCount * 4));
		$mask = (1 << $bits) - 1;
		$indices = array_fill(0, PalettedStorage::SIZE, 0);
		$index = 0;
		foreach ($words as $word) {
			for ($shift = 0, $end = $perWord * $bits; $shift < $end && $index < PalettedStorage::SIZE; $shift += $bits) {
				$indices[$index++] = ($word >> $shift) & $mask;
			}
		}

		$size = $this->zigzagVarInt();
		if ($size < 1 || $size > PalettedStorage::SIZE) {
			throw new ChunkDecodeException("Invalid palette length $size");
		}
		$palette = [];
		for ($i = 0; $i < $size; ++$i) {
			$palette[] = $this->zigzagVarInt();
		}
		foreach ($indices as $value) {
			if ($value >= $size) {
				throw new ChunkDecodeException("Palette index $value out of range");
			}
		}

		return new PalettedStorage($palette, $indices);
	}

	private function byte() : int
	{
		if ($this->offset >= strlen($this->buffer)) {
			throw new ChunkDecodeException('Unexpected end of chunk data');
		}

		return ord($this->buffer[$this->offset++]);
	}

	private function bytes(int $length) : string
	{
		if ($this->offset + $length > strlen($this->buffer)) {
			throw new ChunkDecodeException('Unexpected end of chunk data');
		}
		$bytes = substr($this->buffer, $this->offset, $length);
		$this->offset += $length;

		return $bytes;
	}

	private function zigzagVarInt() : int
	{
		$value = 0;
		for ($shift = 0; $shift < 35; $shift += 7) {
			$byte = $this->byte();
			$value |= ($byte & 0x7f) << $shift;
			if (($byte & 0x80) === 0) {
				$value &= 0xffffffff;

				return ($value >> 1) ^ -($value & 1);
			}
		}
		throw new ChunkDecodeException('VarInt is too long');
	}
}
