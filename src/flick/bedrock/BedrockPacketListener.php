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

namespace flick\bedrock;

use pocketmine\network\mcpe\protocol\DataPacket;

interface BedrockPacketListener
{
	/**
	 * Every packet the proxy sends once the login is done, StartGame included.
	 */
	public function onBedrockPacket(DataPacket $packet) : void;

	/**
	 * The proxy dropped the player, $reason is what a Bedrock client would show.
	 */
	public function onBedrockDisconnect(string $reason) : void;
}
