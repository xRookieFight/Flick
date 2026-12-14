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

namespace flick\tests\protocol;

use flick\protocol\PacketWriter;
use flick\protocol\TextComponent;
use PHPUnit\Framework\TestCase;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\StringTag;

final class TextComponentTest extends TestCase
{
	public function testPlainTranslation() : void
	{
		$component = TextComponent::fromBedrockTranslation('%multiplayer.player.joined', ['Steve']);

		self::assertInstanceOf(CompoundTag::class, $component);
		self::assertSame('multiplayer.player.joined', $component->getString('translate'));
		self::assertSame('Steve', $component->getListTag('with')?->get(0)->getString('text'));
	}

	public function testColouredTranslationWithText() : void
	{
		$component = TextComponent::fromBedrockTranslation('§e%multiplayer.player.left%death.attack.generic tail', ['Alex']);

		self::assertInstanceOf(CompoundTag::class, $component);
		$extra = $component->getListTag('extra')?->getValue() ?? [];
		self::assertCount(4, $extra);
		self::assertSame('§e', $extra[0]->getString('text'));
		self::assertSame('multiplayer.player.left', $extra[1]->getString('translate'));
		self::assertNotNull($extra[1]->getListTag('with'));
		self::assertSame('death.attack.generic', $extra[2]->getString('translate'));
		self::assertNull($extra[2]->getListTag('with'));
		self::assertSame(' tail', $extra[3]->getString('text'));
	}

	public function testBareKey() : void
	{
		$component = TextComponent::fromBedrockTranslation('chat.type.text', ['Steve', 'hi']);

		self::assertInstanceOf(CompoundTag::class, $component);
		self::assertSame('chat.type.text', $component->getString('translate'));
		self::assertCount(2, $component->getListTag('with')?->getValue() ?? []);
	}

	public function testNoKey() : void
	{
		$component = TextComponent::fromBedrockTranslation('100% fine', []);

		self::assertEquals(new StringTag('100% fine'), $component);
	}

	public function testRawText() : void
	{
		$component = TextComponent::fromBedrockRawText('{"rawtext":[{"text":"Hi "},{"translate":"chat.type.text","with":{"rawtext":[{"text":"a"},{"text":"b"}]}}]}');

		self::assertInstanceOf(CompoundTag::class, $component);
		$extra = $component->getListTag('extra')?->getValue() ?? [];
		self::assertSame('Hi ', $extra[0]->getString('text'));
		self::assertSame('chat.type.text', $extra[1]->getString('translate'));
		self::assertCount(2, $extra[1]->getListTag('with')?->getValue() ?? []);
		self::assertEquals(new StringTag('not json'), TextComponent::fromBedrockRawText('not json'));

		// network NBT has to encode without complaining about mixed lists
		self::assertNotSame('', (new PacketWriter(0))->nbt($component)->getData());
	}
}
