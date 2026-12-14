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

namespace flick\tests\java\world;

use flick\java\mapping\BiomeMapper;
use flick\java\mapping\BlockMapper;
use flick\java\protocol\JavaProtocol;
use flick\java\protocol\PacketReader;
use flick\java\session\JavaRegistries;
use flick\bedrock\world\BedrockChunkReader;
use flick\bedrock\world\ChunkDecodeException;
use flick\java\world\ChunkTranslator;
use PHPUnit\Framework\TestCase;
use function chr;
use function pack;
use function str_repeat;

final class ChunkTranslatorTest extends TestCase
{
	private const RESOURCES = __DIR__ . '/../../../resources/java';
	private const AIR_HASH = 3690217760;
	private const STONE_HASH = 2150698529;
	private const PLAINS = 1;

	private static function zigzag(int $value) : string
	{
		$value = (($value << 1) ^ ($value >> 31)) & 0xffffffff;
		$out = '';
		while ($value >= 0x80) {
			$out .= chr(($value & 0x7f) | 0x80);
			$value >>= 7;
		}

		return $out . chr($value);
	}

	/**
	 * One overworld section of air with stone at the given spots, plus a plains biome everywhere.
	 *
	 * @param array<int, array{int, int, int}> $stone
	 */
	private static function payload(array $stone) : string
	{
		$words = array_fill(0, 128, 0);
		foreach ($stone as [$x, $y, $z]) {
			$index = ($x << 8) | ($z << 4) | $y;
			$words[$index >> 5] |= 1 << ($index & 31);
		}
		$payload = "\x08\x01" . chr((1 << 1) | 1) . pack('V*', ...$words)
			. self::zigzag(2) . self::zigzag(self::AIR_HASH | ~0xffffffff) . self::zigzag(self::STONE_HASH | ~0xffffffff);
		$payload .= "\x01" . self::zigzag(self::PLAINS) . str_repeat("\xff", 23);

		return $payload . "\x00";
	}

	private function translator() : ChunkTranslator
	{
		return new ChunkTranslator(
			BlockMapper::load(self::RESOURCES . '/mappings'),
			BiomeMapper::load(self::RESOURCES . '/mappings'),
			new JavaRegistries(self::RESOURCES),
			true
		);
	}

	public function testBlocksHeightmapsAndLight() : void
	{
		$registries = new JavaRegistries(self::RESOURCES);
		$data = $this->translator()->translate(3, -2, 0, 1, self::payload([[1, 2, 3], [15, 15, 15]]));
		$in = new PacketReader($data);

		self::assertSame(JavaProtocol::PLAY_C_LEVEL_CHUNK_WITH_LIGHT, $in->varInt());
		self::assertSame(3, $in->int());
		self::assertSame(-2, $in->int());

		self::assertSame(2, $in->varInt());
		$heightmaps = [];
		for ($i = 0; $i < 2; ++$i) {
			$type = $in->varInt();
			$longs = [];
			for ($l = $in->varInt(); $l > 0; --$l) {
				$longs[] = $in->long();
			}
			$heightmaps[$type] = $longs;
		}
		self::assertCount(37, $heightmaps[1]);
		self::assertSame(3, self::unpackValue($heightmaps[1], 9, (3 << 4) | 1));
		self::assertSame(16, self::unpackValue($heightmaps[1], 9, (15 << 4) | 15));
		self::assertSame(0, self::unpackValue($heightmaps[1], 9, 0));
		self::assertSame(3, self::unpackValue($heightmaps[4], 9, (3 << 4) | 1));

		$sections = new PacketReader($in->byteArray());
		self::assertSame(2, $sections->short());
		self::assertSame(0, $sections->short());
		self::assertSame(4, $sections->byte());
		self::assertSame(2, $sections->varInt());
		self::assertSame([0, 1], [$sections->varInt(), $sections->varInt()]);
		$longs = [];
		for ($l = 0; $l < 256; ++$l) {
			$longs[] = $sections->long();
		}
		self::assertSame(1, self::unpackValue($longs, 4, (2 << 8) | (3 << 4) | 1));
		self::assertSame(1, self::unpackValue($longs, 4, 4095));
		self::assertSame(0, self::unpackValue($longs, 4, (1 << 8) | (3 << 4) | 1));
		self::assertSame(0, $sections->byte());
		self::assertSame($registries->getBiomeId('minecraft:plains'), $sections->varInt());

		for ($section = 1; $section < 24; ++$section) {
			self::assertSame([0, 0, 0, 0], [$sections->short(), $sections->short(), $sections->byte(), $sections->varInt()]);
			self::assertSame(0, $sections->byte());
			self::assertSame($registries->getBiomeId('minecraft:plains'), $sections->varInt());
		}
		self::assertSame(0, $sections->remaining());

		self::assertSame(0, $in->varInt());
		self::assertSame([1, (1 << 26) - 1], [$in->varInt(), $in->long()]);
		self::assertSame(0, $in->varInt());
		self::assertSame(0, $in->varInt());
		self::assertSame([1, (1 << 26) - 1], [$in->varInt(), $in->long()]);
		self::assertSame(26, $in->varInt());
		for ($i = 0; $i < 26; ++$i) {
			self::assertSame(str_repeat("\xff", 2048), $in->byteArray());
		}
		self::assertSame(0, $in->varInt());
		self::assertSame(0, $in->remaining());
	}

	public function testTruncatedPayload() : void
	{
		$this->expectException(ChunkDecodeException::class);
		BedrockChunkReader::read("\x08\x01\x03\x00", 1, -4, 24);
	}

	/**
	 * @param int[] $longs
	 */
	private static function unpackValue(array $longs, int $bits, int $index) : int
	{
		$perLong = intdiv(64, $bits);

		return ($longs[intdiv($index, $perLong)] >> (($index % $perLong) * $bits)) & ((1 << $bits) - 1);
	}
}
