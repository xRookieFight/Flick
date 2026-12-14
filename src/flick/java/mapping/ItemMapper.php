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

final class ItemMapper
{
	use LoadsMappings;

	private const FILE = 'items.json';

	private function __construct(private array $data)
	{
	}

	public function toJava(string $bedrockName, int $meta, ?int $blockStateHash) : ?int
	{
		$blocks = $this->data['blocks'][$bedrockName] ?? null;
		if ($blocks !== null) {
			if ($blockStateHash === null || $blockStateHash === 0) {
				return $blocks[array_key_first($blocks)];
			}
			return $blocks[$blockStateHash < 0 ? $blockStateHash + 0x100000000 : $blockStateHash] ?? null;
		}

		$variants = $this->data['meta'][$bedrockName] ?? [];
		$meta &= 0xffff;
		return array_key_exists($meta, $variants) ? $variants[$meta] : ($variants[''] ?? null);
	}

	/** @return array{name: string, meta: int, blockHash: ?int}|null */
	public function toBedrock(int $javaItemId) : ?array
	{
		$item = $this->data['reverse'][$javaItemId] ?? null;
		if ($item === null) {
			return null;
		}
		return ['name' => $item['name'], 'meta' => $item['meta'], 'blockHash' => $item['block_hash']];
	}
}
