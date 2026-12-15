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

namespace flick\java\session;

use flick\java\protocol\TextComponent;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;
use function count;
use function implode;
use function is_array;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;
use function json_decode;
use function json_encode;
use function max;
use function mb_strlen;
use function min;
use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_THROW_ON_ERROR;

/**
 * A Bedrock form shown as a Java dialog. Buttons and the exit action send their index back as additions, custom form
 * inputs are keyed by their element index.
 */
final class Form
{
	private const TYPE_SIMPLE = 'form';
	private const TYPE_MODAL = 'modal';
	private const TYPE_CUSTOM = 'custom_form';
	private const BUTTON_WIDTH = 200;
	private const TEXT_WIDTH = 300;
	private const TEXT_MAX_LENGTH = 256;
	private const BUTTON_KEY = 'button_id';
	private const EXIT_KEY = 'exit';

	/**
	 * @param array<string, mixed> $data
	 */
	private function __construct(
		private readonly string $type,
		private readonly array $data
	) {
	}

	public static function parse(string $json) : ?self
	{
		try {
			$data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			return null;
		}
		if (!is_array($data) || !is_string($data['type'] ?? null)) {
			return null;
		}
		return match ($data['type']) {
			self::TYPE_SIMPLE, self::TYPE_MODAL, self::TYPE_CUSTOM => new self($data['type'], $data),
			default => null,
		};
	}

	public function toDialog(string $actionId) : CompoundTag
	{
		$exit = self::button('gui.cancel', $actionId, CompoundTag::create()->setByte(self::EXIT_KEY, 1));
		$dialog = CompoundTag::create()
			->setTag('title', TextComponent::fromLegacy(self::text($this->data['title'] ?? '')))
			->setByte('can_close_with_escape', 1)
			->setByte('pause', 0)
			->setString('after_action', 'close');

		$body = [];
		$inputs = [];
		$actions = [];
		if ($this->type === self::TYPE_MODAL) {
			$body[] = self::text($this->data['content'] ?? '');
			$actions[] = self::button(self::text($this->data['button1'] ?? ''), $actionId, CompoundTag::create()->setInt(self::BUTTON_KEY, 0));
			$actions[] = self::button(self::text($this->data['button2'] ?? ''), $actionId, CompoundTag::create()->setInt(self::BUTTON_KEY, 1));
		} elseif ($this->type === self::TYPE_SIMPLE) {
			$body[] = self::text($this->data['content'] ?? '');
			foreach ($this->simpleElements() as $element) {
				$type = $element['type'] ?? 'button';
				if ($type === 'button') {
					$actions[] = self::button(self::text($element['text'] ?? ''), $actionId, CompoundTag::create()->setInt(self::BUTTON_KEY, count($actions)));
				} elseif ($type === 'label' || $type === 'header') {
					$body[] = self::text($element['text'] ?? '');
				}
			}
		} else {
			foreach ($this->customElements() as $index => $element) {
				$input = self::input((string) $index, $element);
				if ($input !== null) {
					$inputs[] = $input;
				} elseif (($element['type'] ?? '') === 'label' || ($element['type'] ?? '') === 'header') {
					$body[] = self::text($element['text'] ?? '');
				}
			}
			$actions[] = self::button('gui.done', $actionId, null);
		}

		$messages = [];
		foreach ($body as $text) {
			if ($text !== '') {
				$messages[] = CompoundTag::create()
					->setString('type', 'minecraft:plain_message')
					->setTag('contents', TextComponent::fromLegacy($text))
					->setInt('width', self::TEXT_WIDTH);
			}
		}
		if ($messages !== []) {
			$dialog->setTag('body', new ListTag($messages));
		}
		if ($inputs !== []) {
			$dialog->setTag('inputs', new ListTag($inputs));
		}

		// multi action dialogs need at least one button
		if ($actions === []) {
			return $dialog->setString('type', 'minecraft:notice')->setTag('action', $exit);
		}
		return $dialog
			->setString('type', 'minecraft:multi_action')
			->setTag('actions', new ListTag($actions))
			->setTag('exit_action', $exit)
			->setInt('columns', 1);
	}

	/**
	 * The Bedrock response JSON for a click, or null when the player closed the form.
	 */
	public function response(?CompoundTag $payload) : ?string
	{
		$payload ??= CompoundTag::create();
		if ($payload->getTag(self::EXIT_KEY) !== null) {
			return null;
		}
		if ($this->type === self::TYPE_CUSTOM) {
			return $this->customResponse($payload);
		}
		$button = $payload->getTag(self::BUTTON_KEY);
		if (!$button instanceof IntTag) {
			return null;
		}
		if ($this->type === self::TYPE_MODAL) {
			return $button->getValue() === 0 ? 'true' : 'false';
		}
		return (string) $button->getValue();
	}

	private function customResponse(CompoundTag $payload) : string
	{
		$values = [];
		foreach ($this->customElements() as $index => $element) {
			$tag = $payload->getTag((string) $index);
			$values[] = match ($element['type'] ?? '') {
				'toggle' => $tag instanceof ByteTag ? $tag->getValue() !== 0 : ($element['default'] ?? false) === true,
				'slider' => $tag instanceof FloatTag ? $tag->getValue() : self::floatValue($element['default'] ?? $element['min'] ?? 0),
				'step_slider', 'dropdown' => $tag instanceof StringTag ? self::intValue($tag->getValue()) : self::intValue($element['default'] ?? 0),
				'input' => $tag instanceof StringTag ? $tag->getValue() : self::text($element['default'] ?? ''),
				default => null,
			};
		}
		return json_encode($values, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
	}

	/**
	 * Old forms list buttons, newer ones mix them with labels, headers and dividers in elements.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function simpleElements() : array
	{
		$elements = $this->data['elements'] ?? $this->data['buttons'] ?? [];
		return self::elementList($elements);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function customElements() : array
	{
		return self::elementList($this->data['content'] ?? []);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private static function elementList(mixed $elements) : array
	{
		if (!is_array($elements)) {
			return [];
		}
		$list = [];
		foreach ($elements as $element) {
			$list[] = is_array($element) ? $element : [];
		}
		return $list;
	}

	/**
	 * @param array<string, mixed> $element
	 */
	private static function input(string $key, array $element) : ?CompoundTag
	{
		$label = TextComponent::fromLegacy(self::text($element['text'] ?? ''));
		$input = CompoundTag::create()->setString('key', $key)->setTag('label', $label);
		switch ($element['type'] ?? '') {
			case 'toggle':
				return $input->setString('type', 'minecraft:boolean')->setByte('initial', ($element['default'] ?? false) === true ? 1 : 0);
			case 'input':
				$initial = self::text($element['default'] ?? '');
				return $input->setString('type', 'minecraft:text')
					->setString('initial', $initial)
					->setInt('max_length', max(self::TEXT_MAX_LENGTH, mb_strlen($initial)))
					->setInt('width', self::BUTTON_WIDTH);
			case 'slider':
				$min = self::floatValue($element['min'] ?? 0);
				$max = max($min + 1, self::floatValue($element['max'] ?? $min + 1));
				$input->setString('type', 'minecraft:number_range')
					->setFloat('start', $min)
					->setFloat('end', $max)
					->setFloat('initial', min($max, max($min, self::floatValue($element['default'] ?? $min))))
					->setInt('width', self::BUTTON_WIDTH);
				$step = self::floatValue($element['step'] ?? 0);
				return $step > 0 ? $input->setFloat('step', $step) : $input;
			case 'dropdown':
				return self::options($input, $element['options'] ?? [], $element['default'] ?? 0);
			case 'step_slider':
				return self::options($input, $element['steps'] ?? [], $element['default'] ?? 0);
			default:
				return null;
		}
	}

	private static function options(CompoundTag $input, mixed $options, mixed $default) : CompoundTag
	{
		$default = self::intValue($default);
		$entries = [];
		foreach (is_array($options) ? $options : [] as $index => $option) {
			$entries[] = CompoundTag::create()
				->setString('id', (string) $index)
				->setTag('display', TextComponent::fromLegacy(self::text($option)))
				->setByte('initial', $index === $default ? 1 : 0);
		}
		// the client refuses an option input without options
		if ($entries === []) {
			$entries[] = CompoundTag::create()->setString('id', '0')->setString('display', '');
		}
		return $input->setString('type', 'minecraft:single_option')
			->setTag('options', new ListTag($entries))
			->setInt('width', self::BUTTON_WIDTH);
	}

	private static function button(string $label, string $actionId, ?CompoundTag $additions) : CompoundTag
	{
		$action = CompoundTag::create()->setString('type', 'minecraft:dynamic/custom')->setString('id', $actionId);
		if ($additions !== null) {
			$action->setTag('additions', $additions);
		}
		return CompoundTag::create()
			->setTag('label', TextComponent::fromLegacy($label))
			->setInt('width', self::BUTTON_WIDTH)
			->setTag('action', $action);
	}

	/**
	 * Form text is a plain string or a rawtext object, only the plain parts of the latter survive.
	 */
	private static function text(mixed $value) : string
	{
		if (is_string($value)) {
			return $value;
		}
		if (is_array($value) && is_array($value['rawtext'] ?? null)) {
			$parts = [];
			foreach ($value['rawtext'] as $part) {
				if (is_array($part)) {
					$parts[] = self::text($part['text'] ?? $part['translate'] ?? '');
				}
			}
			return implode('', $parts);
		}
		return is_int($value) || is_float($value) ? (string) $value : '';
	}

	private static function intValue(mixed $value) : int
	{
		return is_numeric($value) ? (int) $value : 0;
	}

	private static function floatValue(mixed $value) : float
	{
		return is_numeric($value) ? (float) $value : 0.0;
	}
}
