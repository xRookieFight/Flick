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

namespace flick;

use aquarelay\plugin\Plugin;

class Flick extends Plugin
{
	public function onEnable() : void
	{
		$this->saveDefaultConfig();
	}
}
