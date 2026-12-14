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

namespace flick\tests\java\translator;

use flick\java\translator\clientbound\PlayerListTranslator;
use PHPUnit\Framework\TestCase;

final class PlayerListTranslatorTest extends TestCase
{
	public function testProfileName() : void
	{
		self::assertSame('Steve', PlayerListTranslator::profileName('Steve'));
		self::assertSame('Cool_Builder_42', PlayerListTranslator::profileName('Cool Builder 42'));
		self::assertSame('ABCDEFGHIJKLMNOP', PlayerListTranslator::profileName('ABCDEFGHIJKLMNOPQRS'));
		self::assertSame('Player', PlayerListTranslator::profileName(''));
	}
}
