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
use flick\java\session\GameSession;
use flick\java\translator\BedrockTranslator;
use pocketmine\network\mcpe\protocol\AddItemActorPacket;
use pocketmine\network\mcpe\protocol\DataPacket;
use Ramsey\Uuid\Uuid;

/**
 * @implements BedrockTranslator<AddItemActorPacket>
 */
final class AddItemActorTranslator implements BedrockTranslator
{
	private const DATA_ITEM = 8;
	private const DATA_TYPE_ITEM_STACK = 7;
	private const DATA_END = 0xff;

	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$type = $session->getEdition()->getEntityMapper()->toJava('minecraft:item');
		if ($type === null) {
			return;
		}
		$entity = $session->getEntities()->spawn(
			$packet->actorRuntimeId,
			$packet->actorUniqueId,
			Uuid::uuid4(),
			$type,
			false,
			$packet->position,
			0,
			0,
			0
		);
		$writer = (new PacketWriter(JavaProtocol::PLAY_C_SET_ENTITY_DATA))
			->varInt($entity->javaId)
			->byte(self::DATA_ITEM)
			->varInt(self::DATA_TYPE_ITEM_STACK);
		$session->getInventory()->writeItem($writer, $packet->item->getItemStack());
		$session->sendPlay($writer->byte(self::DATA_END));
	}
}
