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

namespace flick\protocol;

use pocketmine\nbt\tag\StringTag;
use pocketmine\nbt\tag\Tag;

/**
 * Text as the Java client takes it over the network. Bedrock text is legacy § formatted, and Java still renders §
 * codes inside a plain string component, so that is all it takes for now.
 */
final class TextComponent
{
	public static function fromLegacy(string $text) : Tag
	{
		return new StringTag($text);
	}
}
