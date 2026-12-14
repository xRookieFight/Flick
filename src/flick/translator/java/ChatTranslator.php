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

namespace flick\translator\java;

use flick\protocol\PacketReader;
use flick\session\GameSession;
use flick\translator\JavaTranslator;
use pocketmine\network\mcpe\protocol\TextPacket;

/**
 * Signatures, timestamps and the acknowledgement bits that follow the message mean nothing to Bedrock.
 */
final class ChatTranslator implements JavaTranslator
{
	private const MAX_LENGTH = 256;

	public function translate(GameSession $session, PacketReader $in) : void
	{
		$message = $in->string(self::MAX_LENGTH);

		$packet = new TextPacket();
		$packet->type = TextPacket::TYPE_CHAT;
		$packet->sourceName = $session->getBedrockName();
		$packet->message = $message;
		$session->getClient()->sendPacket($packet);
	}
}
