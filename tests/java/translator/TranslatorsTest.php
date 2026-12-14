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

use flick\java\protocol\JavaProtocol;
use flick\java\translator\clientbound\LevelChunkTranslator;
use flick\java\translator\serverbound\MovePlayerTranslator;
use flick\java\translator\Translators;
use PHPUnit\Framework\TestCase;
use pocketmine\network\mcpe\protocol\LevelChunkPacket;
use pocketmine\network\mcpe\protocol\SetDifficultyPacket;

final class TranslatorsTest extends TestCase
{
	public function testLookups() : void
	{
		$translators = Translators::createDefault();

		self::assertInstanceOf(LevelChunkTranslator::class, $translators->getBedrock(new LevelChunkPacket()));
		self::assertInstanceOf(MovePlayerTranslator::class, $translators->getJava(JavaProtocol::PLAY_S_MOVE_PLAYER_POS_ROT));
		self::assertNull($translators->getJava(JavaProtocol::PLAY_S_KEEP_ALIVE));
	}

	public function testRegisterReplaces() : void
	{
		$translators = Translators::createDefault();
		$translator = new MovePlayerTranslator(false, false);
		$translators->registerJava(JavaProtocol::PLAY_S_MOVE_PLAYER_POS, $translator);

		self::assertSame($translator, $translators->getJava(JavaProtocol::PLAY_S_MOVE_PLAYER_POS));
		self::assertNull($translators->getBedrock(new SetDifficultyPacket()));
	}
}
