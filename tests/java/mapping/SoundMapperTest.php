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

use flick\java\mapping\SoundMapper;
use PHPUnit\Framework\TestCase;

final class SoundMapperTest extends TestCase
{
	private SoundMapper $mapper;

	protected function setUp() : void
	{
		$this->mapper = SoundMapper::load(__DIR__ . '/../../../resources/java/mappings');
	}

	public function testSounds() : void
	{
		self::assertSame(['minecraft:entity.pig.ambient', 6], $this->mapper->toJava('mob.pig.say'));
		self::assertNull($this->mapper->toJava('custom.missing'));
		self::assertSame('note.harp', $this->mapper->noteSound(0));
		self::assertNull($this->mapper->noteSound(99));
	}

	public function testLevelSoundEvents() : void
	{
		self::assertSame('mob.pig.say', $this->mapper->forEvent('ambient', 'minecraft:pig', null)[0] ?? null);
		self::assertSame('random.levelup', $this->mapper->forEvent('levelup', '', null)[0] ?? null);
		self::assertSame('place.stone', $this->mapper->forEvent('place', '', 999999)[0] ?? null);
		self::assertNull($this->mapper->forEvent('place', '', null));
		self::assertNull($this->mapper->forEvent('custom.missing', '', null));
	}
}
