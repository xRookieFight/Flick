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

use flick\java\mapping\EntityMapper;
use PHPUnit\Framework\TestCase;

final class EntityMapperTest extends TestCase
{
	public function testEntityTypes() : void
	{
		$mapper = EntityMapper::load(__DIR__ . '/../../../resources/java/mappings');
		self::assertSame(156, $mapper->toJava('minecraft:player'));
		self::assertSame(151, $mapper->toJava('minecraft:zombie'));
		self::assertSame(32, $mapper->toJava('minecraft:creeper'));
		self::assertSame(89, $mapper->toJava('minecraft:boat'));
		self::assertSame(49, $mapper->toJava('minecraft:xp_orb'));
		self::assertNull($mapper->toJava('minecraft:agent'));
		self::assertNull($mapper->toJava('minecraft:frostbite'));
		self::assertNull($mapper->toJava('custom:missing'));
	}
}
