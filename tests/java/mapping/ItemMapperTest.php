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

use flick\java\mapping\ItemMapper;
use PHPUnit\Framework\TestCase;

final class ItemMapperTest extends TestCase
{
	private const DIR = __DIR__ . '/../../../resources/java/mappings';

	public function testMetaAndLegacyColors() : void
	{
		$mapper = ItemMapper::load(self::DIR);
		self::assertSame(240, $mapper->toJava('minecraft:wool', 0, null));
		self::assertSame(251, $mapper->toJava('minecraft:wool', 11, null));
		self::assertSame(254, $mapper->toJava('minecraft:wool', 14, null));
		self::assertSame(1115, $mapper->toJava('minecraft:bed', 0, null));
		self::assertSame(1129, $mapper->toJava('minecraft:bed', 14, null));
		self::assertSame(1125, $mapper->toJava('minecraft:bed', 99, null));
		self::assertSame(1310, $mapper->toJava('minecraft:banner', 1, null));
		self::assertSame(923, $mapper->toJava('minecraft:arrow', 0, null));
		self::assertSame(1323, $mapper->toJava('minecraft:arrow', 6, null));
		self::assertSame(964, $mapper->toJava('minecraft:diamond_sword', 50, null));
		self::assertNull($mapper->toJava('minecraft:bucket', 8, null));
		self::assertSame(1041, $mapper->toJava('minecraft:water_bucket', 0, null));
		self::assertNull($mapper->toJava('custom:missing', 0, null));
	}

	public function testBlockStateFilter() : void
	{
		$mapper = ItemMapper::load(self::DIR);
		self::assertSame(0, $mapper->toJava('minecraft:air', 0, 3690217760));
		self::assertSame(1, $mapper->toJava('minecraft:stone', 0, null));
		self::assertSame(469, $mapper->toJava('minecraft:oak_stairs', 0, 4172483059));
		self::assertSame(469, $mapper->toJava('minecraft:oak_stairs', 0, 4172483059 - 0x100000000));
		self::assertSame(161, $mapper->toJava('minecraft:oak_log', 0, 825916963));
		self::assertNull($mapper->toJava('minecraft:oak_log', 0, 4065577688));
		self::assertNull($mapper->toJava('minecraft:oak_log', 0, 2150698529));
	}

	public function testCreativeItems() : void
	{
		$mapper = ItemMapper::load(self::DIR);
		self::assertSame(['name' => 'minecraft:bed', 'meta' => 14, 'blockHash' => null], $mapper->toBedrock(1129));
		self::assertSame(['name' => 'minecraft:red_wool', 'meta' => 0, 'blockHash' => 1885700022], $mapper->toBedrock(254));
		self::assertSame(['name' => 'minecraft:brown_mushroom_block', 'meta' => 0, 'blockHash' => 203547508], $mapper->toBedrock(415));
		self::assertNull($mapper->toBedrock(-1));
	}

	public function testEveryReverseEntryRoundTrips() : void
	{
		$mapper = ItemMapper::load(self::DIR);
		$data = json_decode(file_get_contents(self::DIR . '/items.json'), true, flags: JSON_THROW_ON_ERROR);
		foreach ($data['reverse'] as $id => $_) {
			$item = $mapper->toBedrock($id);
			self::assertSame($id, $mapper->toJava($item['name'], $item['meta'], $item['blockHash']));
		}
	}
}
