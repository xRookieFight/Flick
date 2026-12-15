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
use pocketmine\nbt\tag\CompoundTag;

final class CustomClickActionTranslator implements JavaTranslator
{
	private const MAX_PAYLOAD = 65536;

	public function translate(GameSession $session, PacketReader $in) : void
	{
		$id = $in->string();
		// the payload is length prefixed network NBT, an end tag when the dialog sent nothing
		$payload = (new PacketReader($in->byteArray(self::MAX_PAYLOAD)))->nbt();
		$session->getForms()->onClick($id, $payload instanceof CompoundTag ? $payload : null);
	}
}
