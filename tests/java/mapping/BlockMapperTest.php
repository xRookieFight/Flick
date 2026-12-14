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

namespace flick\tests\java\mapping;

use flick\java\mapping\BlockMapper;
use PHPUnit\Framework\TestCase;

final class BlockMapperTest extends TestCase
{
	private const DIR = __DIR__ . '/../../../resources/java/mappings';
	private const JAVA_26_2_STATE_COUNT = 32366;
	// SHA256 of the little endian network_id fields in BedrockData palette order.
	private const PALETTE_HASH = 'ad0c24461b0c4284129caa15abffb0b53fdb1ce60df950295b54c7fd53681200';

	public function testPaletteOrderAndNetworkHashes() : void
	{
		$mapper = BlockMapper::load(self::DIR);
		self::assertSame($mapper, BlockMapper::load(self::DIR));
		self::assertSame('1.26.70', $mapper->getBedrockVersion());
		self::assertSame(0, $mapper->getJavaAir());
		self::assertSame(1, $mapper->getFallback());

		$cases = [
			'cyan_terracotta' => [0, 973836165, 11453],
			'oak_stairs east bottom straight' => [2061, 4172483059, 3978],
			'oak_stairs east bottom inner_left' => [2069, 705466535, 3980],
			'stone' => [3524, 2150698529, 1],
			'oak_door east lower left closed' => [8109, 650702320, 5714],
			'redstone_wire west side' => [8183, 1005491186, 5170],
			'unknown' => [11977, 147887818, 11],
			'oak_fence west' => [15639, 3665119106, 6995],
			'grass_block snowy=false' => [17307, 3727763636, 9],
			'air' => [19888, 3690217760, 0],
			'poplar_log' => [23873, 391599337, 1],
			'dandelion' => [25046, 2383143704, 2321]
		];
		foreach ($cases as $name => [$runtimeId, $hash, $javaId]) {
			self::assertSame($hash, $mapper->hashOfRuntimeId($runtimeId), $name);
			self::assertSame($javaId, $mapper->toJavaByRuntimeId($runtimeId), $name);
			self::assertSame($javaId, $mapper->toJavaByHash($hash), $name);
		}
		self::assertSame(0, $mapper->toJavaByHash(3690217760 - 0x100000000));
	}

	public function testUnknownState() : void
	{
		$mapper = BlockMapper::load(self::DIR);
		self::assertSame(1, $mapper->toJavaByHash(0));
		self::assertSame(1, $mapper->toJavaByRuntimeId(-1));
		self::assertSame(1, $mapper->toJavaByRuntimeId(25047));
		self::assertNull($mapper->hashOfRuntimeId(25047));
	}

	public function testAllStatesAreInRange() : void
	{
		$data = json_decode(file_get_contents(self::DIR . '/blocks.json'), true, flags: JSON_THROW_ON_ERROR);
		self::assertSame('26.2', $data['java_version']);
		self::assertCount(25047, $data['states']);
		$hashes = array_column($data['states'], 0);
		self::assertSame(self::PALETTE_HASH, hash('sha256', pack('V*', ...$hashes)));
		self::assertCount(count($data['states']), array_flip($hashes));
		self::assertGreaterThanOrEqual(0, min($hashes));
		self::assertLessThanOrEqual(0xffffffff, max($hashes));
		$ids = array_column($data['states'], 1);
		self::assertCount(count($data['states']), $ids);
		self::assertGreaterThanOrEqual(0, min($ids));
		self::assertLessThan(self::JAVA_26_2_STATE_COUNT, max($ids));
	}
}
