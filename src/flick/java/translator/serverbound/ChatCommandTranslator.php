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

namespace flick\java\translator\serverbound;

use flick\java\protocol\PacketReader;
use flick\java\session\GameSession;
use flick\java\translator\JavaTranslator;
use pocketmine\network\mcpe\protocol\CommandRequestPacket;
use pocketmine\network\mcpe\protocol\types\command\CommandOriginData;
use Ramsey\Uuid\Uuid;

/**
 * CHAT_COMMAND and CHAT_COMMAND_SIGNED, both start with the command without its slash.
 */
final class ChatCommandTranslator implements JavaTranslator
{
	public function translate(GameSession $session, PacketReader $in) : void
	{
		$command = $in->string();

		$origin = new CommandOriginData();
		$origin->type = CommandOriginData::ORIGIN_PLAYER;
		$origin->uuid = Uuid::uuid4();
		$origin->requestId = '';
		$origin->playerActorUniqueId = $session->getStartGame()?->actorUniqueId ?? 0;
		$session->getClient()->sendPacket(CommandRequestPacket::create('/' . $command, $origin, false, '1', 1));
	}
}
