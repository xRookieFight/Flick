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

namespace flick\translator\bedrock;

use flick\protocol\JavaProtocol;
use flick\protocol\PacketWriter;
use flick\protocol\TextComponent;
use flick\session\GameSession;
use flick\translator\BedrockTranslator;
use pocketmine\nbt\tag\Tag;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\TextPacket;

/**
 * Everything ends up as system chat, popups and tips go to the action bar.
 *
 * @implements BedrockTranslator<TextPacket>
 */
final class TextTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$overlay = match ($packet->type) {
			TextPacket::TYPE_POPUP, TextPacket::TYPE_JUKEBOX_POPUP, TextPacket::TYPE_TIP => true,
			default => false,
		};
		$session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_SYSTEM_CHAT))
			->nbt(self::toComponent($packet))
			->bool($overlay));
	}

	private static function toComponent(TextPacket $packet) : Tag
	{
		$message = $packet->message;

		return match ($packet->type) {
			TextPacket::TYPE_CHAT => TextComponent::fromLegacy($packet->sourceName === '' ? $message : "<$packet->sourceName> $message"),
			TextPacket::TYPE_WHISPER => TextComponent::fromLegacy("§7§o$packet->sourceName whispers: $message"),
			TextPacket::TYPE_ANNOUNCEMENT => TextComponent::fromLegacy("[$packet->sourceName] $message"),
			TextPacket::TYPE_JSON, TextPacket::TYPE_JSON_WHISPER, TextPacket::TYPE_JSON_ANNOUNCEMENT => TextComponent::fromBedrockRawText($message),
			default => $packet->needsTranslation ? TextComponent::fromBedrockTranslation($message, $packet->parameters) : TextComponent::fromLegacy($message),
		};
	}
}
