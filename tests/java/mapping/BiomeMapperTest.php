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

use flick\java\mapping\BiomeMapper;
use PHPUnit\Framework\TestCase;

final class BiomeMapperTest extends TestCase
{
	public function testVanillaNamesAndFallback() : void
	{
		$mapper = BiomeMapper::load(__DIR__ . '/../../../resources/java/mappings');
		self::assertSame('minecraft:ocean', $mapper->toJavaName(0));
		self::assertSame('minecraft:plains', $mapper->toJavaName(1));
		self::assertSame('minecraft:swamp', $mapper->toJavaName(6));
		self::assertSame('minecraft:nether_wastes', $mapper->toJavaName(8));
		self::assertSame('minecraft:the_end', $mapper->toJavaName(9));
		self::assertSame('minecraft:plains', $mapper->toJavaName(195));
		self::assertSame('minecraft:plains', $mapper->toJavaName(-1));
	}
}
