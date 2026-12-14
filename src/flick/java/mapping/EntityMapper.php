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

final class EntityMapper
{
	use LoadsMappings;

	private const FILE = 'entities.json';

	private function __construct(private array $entities)
	{
	}

	public function toJava(string $identifier) : ?int
	{
		return $this->entities[$identifier] ?? null;
	}
}
