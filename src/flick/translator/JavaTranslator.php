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

namespace flick\translator;

use flick\protocol\PacketDecodeException;
use flick\protocol\PacketReader;
use flick\session\GameSession;

/**
 * Handles one serverbound Java play packet. Translators are shared by every session, keep state in the session.
 */
interface JavaTranslator
{
	/**
	 * @throws PacketDecodeException
	 */
	public function translate(GameSession $session, PacketReader $in) : void;
}
