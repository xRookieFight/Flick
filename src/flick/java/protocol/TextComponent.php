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

namespace flick\java\protocol;

use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\nbt\tag\Tag;
use function array_filter;
use function array_map;
use function array_push;
use function array_values;
use function assert;
use function count;
use function is_array;
use function is_string;
use function json_decode;
use function preg_match;
use function preg_split;
use function strtolower;
use const PREG_SPLIT_DELIM_CAPTURE;

/**
 * Text as the Java client takes it over the network. Bedrock text is legacy § formatted, those codes turn into
 * component styles so they also reach translated parts.
 */
final class TextComponent
{
	private const TRANSLATION_KEY = '/%([a-zA-Z][a-zA-Z0-9_.\-]*[a-zA-Z0-9_])/';
	private const BARE_KEY = '/^[a-zA-Z][a-zA-Z0-9_\-]*(\.[a-zA-Z0-9_\-]+)+$/';
	private const FORMAT_CODE = '/§(.)/us';

	/** Bedrock has no underline or strikethrough, §m and §n are colours there. */
	private const COLOURS = [
		'0' => 'black',
		'1' => 'dark_blue',
		'2' => 'dark_green',
		'3' => 'dark_aqua',
		'4' => 'dark_red',
		'5' => 'dark_purple',
		'6' => 'gold',
		'7' => 'gray',
		'8' => 'dark_gray',
		'9' => 'blue',
		'a' => 'green',
		'b' => 'aqua',
		'c' => 'red',
		'd' => 'light_purple',
		'e' => 'yellow',
		'f' => 'white',
		'g' => '#DDD605',
		'h' => '#E3D4D1',
		'i' => '#CECACA',
		'j' => '#443A3B',
		'm' => '#971607',
		'n' => '#B4684D',
		'p' => '#DEB12D',
		'q' => '#47A036',
		's' => '#2CBAA8',
		't' => '#9A5CC6',
		'u' => '#EB7114',
		'v' => '#21497B',
	];

	private const FORMATS = [
		'k' => 'obfuscated',
		'l' => 'bold',
		'o' => 'italic',
	];

	public static function fromLegacy(string $text) : Tag
	{
		return self::join(self::parse($text, false, []));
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

		return self::join(self::parse($message, true, $parameters));
	}

	/**
	 * @param string[] $parameters
	 *
	 * @return Tag[]
	 */
	private static function parse(string $message, bool $translate, array $parameters) : array
	{
		// format codes land on the odd indices, the text between them on the even ones
		$parts = preg_split(self::FORMAT_CODE, $message, -1, PREG_SPLIT_DELIM_CAPTURE);
		if ($parts === false) {
			return [new StringTag($message)];
		}
		$components = [];
		$style = [];
		foreach ($parts as $i => $part) {
			if ($i % 2 === 1) {
				$code = strtolower($part);
				if (isset(self::COLOURS[$code])) {
					$style = ['color' => self::COLOURS[$code]];
				} elseif (isset(self::FORMATS[$code])) {
					$style[self::FORMATS[$code]] = true;
				} elseif ($code === 'r') {
					$style = [];
				}
				continue;
			}
			if ($part === '') {
				continue;
			}
			if (!$translate) {
				$components[] = self::styled(new StringTag($part), $style);
				continue;
			}
			$keys = preg_split(self::TRANSLATION_KEY, $part, -1, PREG_SPLIT_DELIM_CAPTURE);
			foreach ($keys === false ? [$part] : $keys as $j => $text) {
				if ($j % 2 === 0) {
					if ($text !== '') {
						$components[] = self::styled(new StringTag($text), $style);
					}
					continue;
				}
				$translation = CompoundTag::create()->setString('translate', $text);
				if ($parameters !== []) {
					$translation->setTag('with', self::list(array_map(
						static fn(string $parameter) : Tag => self::fromBedrockTranslation($parameter, []),
						$parameters
					)));
					$parameters = [];
				}
				$components[] = self::styled($translation, $style);
			}
		}

		return $components;
	}

	/**
	 * @param array<string, string|true> $style
	 */
	private static function styled(Tag $component, array $style) : Tag
	{
		if ($style === []) {
			return $component;
		}
		$compound = $component instanceof StringTag ? CompoundTag::create()->setString('text', $component->getValue()) : $component;
		assert($compound instanceof CompoundTag);
		foreach ($style as $key => $value) {
			if ($value === true) {
				$compound->setByte($key, 1);
			} else {
				$compound->setString($key, $value);
			}
		}

		return $compound;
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
				array_push($components, ...self::parse($entry['text'], false, []));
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
