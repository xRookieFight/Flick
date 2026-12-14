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

namespace flick\java\mapping;

trait LoadsMappings
{
	public static function load(string $dir) : self
	{
		static $instances = [];
		$path = rtrim($dir, '/\\') . '/' . self::FILE;
		return $instances[$path] ??= new self(json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR));
	}
}
