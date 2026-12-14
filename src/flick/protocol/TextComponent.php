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

use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\nbt\tag\Tag;
use function array_filter;
use function array_map;
use function array_values;
use function count;
use function is_array;
use function is_string;
use function json_decode;
use function preg_match;
use function preg_split;
use const PREG_SPLIT_DELIM_CAPTURE;

/**
 * Text as the Java client takes it over the network. Bedrock text is legacy § formatted, and Java still renders §
 * codes inside a plain string component.
 */
final class TextComponent
{
	private const TRANSLATION_KEY = '/%([a-zA-Z][a-zA-Z0-9_.\-]*[a-zA-Z0-9_])/';
	private const BARE_KEY = '/^[a-zA-Z][a-zA-Z0-9_\-]*(\.[a-zA-Z0-9_\-]+)+$/';

	public static function fromLegacy(string $text) : Tag
	{
		return new StringTag($text);
	}

	/**
	 * Bedrock puts %key references for client side translation into the message. Lots of keys match Java ones
	 * (multiplayer.player.joined, death.attack.*), the rest shows up as the key, which beats showing nothing.
	 *
	 * @param string[] $parameters only used by the first key, like the Bedrock client does
	 */
	public static function fromBedrockTranslation(string $message, array $parameters) : Tag
	{
		// a bare key without the % is the whole message, chat.type.text for example
		if (preg_match(self::BARE_KEY, $message) === 1) {
			$message = "%$message";
		}
		// keys land on the odd indices, the text between them on the even ones
		$parts = preg_split(self::TRANSLATION_KEY, $message, -1, PREG_SPLIT_DELIM_CAPTURE);
		if ($parts === false) {
			return new StringTag($message);
		}
		$components = [];
		foreach ($parts as $i => $part) {
			if ($i % 2 === 1) {
				$translation = CompoundTag::create()->setString('translate', $part);
				if ($parameters !== []) {
					$translation->setTag('with', self::list(array_map(
						static fn(string $parameter) : Tag => self::fromBedrockTranslation($parameter, []),
						$parameters
					)));
					$parameters = [];
				}
				$components[] = $translation;
			} elseif ($part !== '') {
				$components[] = new StringTag($part);
			}
		}

		return self::join($components);
	}

	/**
	 * Bedrock's JSON text, {"rawtext":[{"text":...},{"translate":...,"with":...}]}. Selectors and scores are resolved
	 * by the server before sending, whatever is left of them is dropped.
	 */
	public static function fromBedrockRawText(string $json) : Tag
	{
		$data = json_decode($json, true);
		if (!is_array($data) || !is_array($data['rawtext'] ?? null)) {
			return new StringTag($json);
		}

		return self::convertRawText($data['rawtext']);
	}

	private static function convertRawText(array $rawText) : Tag
	{
		$components = [];
		foreach ($rawText as $entry) {
			if (!is_array($entry)) {
				continue;
			}
			if (is_string($entry['text'] ?? null)) {
				$components[] = new StringTag($entry['text']);
			} elseif (is_string($entry['translate'] ?? null)) {
				$with = $entry['with'] ?? [];
				$parameters = match (true) {
					is_array($with['rawtext'] ?? null) => array_map(static fn($part) : Tag => self::convertRawText([$part]), $with['rawtext']),
					is_array($with) => array_map(static fn($value) : Tag => new StringTag((string) $value), array_values(array_filter($with, 'is_scalar'))),
					default => [],
				};
				$translation = CompoundTag::create()->setString('translate', $entry['translate']);
				if ($parameters !== []) {
					$translation->setTag('with', self::list($parameters));
				}
				$components[] = $translation;
			}
		}

		return self::join($components);
	}

	/**
	 * @param Tag[] $components
	 */
	private static function join(array $components) : Tag
	{
		return match (count($components)) {
			0 => new StringTag(''),
			1 => $components[0],
			default => CompoundTag::create()->setString('text', '')->setTag('extra', self::list($components)),
		};
	}

	/**
	 * NBT lists hold one tag type, so plain strings become {text: ...} compounds next to the others.
	 *
	 * @param Tag[] $components
	 */
	private static function list(array $components) : ListTag
	{
		return new ListTag(array_map(
			static fn(Tag $component) : CompoundTag => $component instanceof StringTag ? CompoundTag::create()->setString('text', $component->getValue()) : $component,
			array_values($components)
		));
	}
}
