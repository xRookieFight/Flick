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

namespace flick\java\translator\clientbound;

use flick\java\protocol\JavaProtocol;
use flick\java\protocol\PacketWriter;
use flick\java\protocol\TextComponent;
use flick\java\session\GameSession;
use flick\java\translator\BedrockTranslator;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\SetTitlePacket;

/**
 * @implements BedrockTranslator<SetTitlePacket>
 */
final class SetTitleTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$writer = match ($packet->type) {
			SetTitlePacket::TYPE_CLEAR_TITLE, SetTitlePacket::TYPE_RESET_TITLE => (new PacketWriter(JavaProtocol::PLAY_C_CLEAR_TITLES))
				->bool($packet->type === SetTitlePacket::TYPE_RESET_TITLE),
			SetTitlePacket::TYPE_SET_TITLE => self::text(JavaProtocol::PLAY_C_SET_TITLE_TEXT, $packet, false),
			SetTitlePacket::TYPE_SET_TITLE_JSON => self::text(JavaProtocol::PLAY_C_SET_TITLE_TEXT, $packet, true),
			SetTitlePacket::TYPE_SET_SUBTITLE => self::text(JavaProtocol::PLAY_C_SET_SUBTITLE_TEXT, $packet, false),
			SetTitlePacket::TYPE_SET_SUBTITLE_JSON => self::text(JavaProtocol::PLAY_C_SET_SUBTITLE_TEXT, $packet, true),
			SetTitlePacket::TYPE_SET_ACTIONBAR_MESSAGE => self::text(JavaProtocol::PLAY_C_SET_ACTION_BAR_TEXT, $packet, false),
			SetTitlePacket::TYPE_SET_ACTIONBAR_MESSAGE_JSON => self::text(JavaProtocol::PLAY_C_SET_ACTION_BAR_TEXT, $packet, true),
			// both count in ticks, negative means the client default
			SetTitlePacket::TYPE_SET_ANIMATION_TIMES => (new PacketWriter(JavaProtocol::PLAY_C_SET_TITLES_ANIMATION))
				->int($packet->fadeInTime < 0 ? 10 : $packet->fadeInTime)
				->int($packet->stayTime < 0 ? 70 : $packet->stayTime)
				->int($packet->fadeOutTime < 0 ? 20 : $packet->fadeOutTime),
			default => null,
		};
		if ($writer !== null) {
			$session->sendPlay($writer);
		}
	}

	private static function text(int $packetId, SetTitlePacket $packet, bool $json) : PacketWriter
	{
		return (new PacketWriter($packetId))->nbt($json ? TextComponent::fromBedrockRawText($packet->text) : TextComponent::fromLegacy($packet->text));
	}
}
