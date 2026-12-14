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

namespace flick\java\translator;

use flick\java\session\GameSession;
use pocketmine\network\mcpe\protocol\DataPacket;

/**
 * Handles one Bedrock packet class coming from the server. Translators are shared by every session, keep state in the session.
 *
 * @template T of DataPacket
 */
interface BedrockTranslator
{
	/**
	 * @param T $packet
	 */
	public function translate(GameSession $session, DataPacket $packet) : void;
}
