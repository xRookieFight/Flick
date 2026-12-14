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

use flick\java\protocol\JavaProtocol;
use flick\java\protocol\PacketWriter;
use flick\java\protocol\TextComponent;
use pocketmine\network\mcpe\protocol\types\BossBarColor;
use pocketmine\network\mcpe\protocol\types\BossBarOverlay;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

/**
 * Boss bars the Java client is showing. It crashes on an update for a bar it never got, so every update checks here.
 */
final class BossBarTracker
{
	private const ACTION_ADD = 0;
	private const ACTION_REMOVE = 1;
	private const ACTION_HEALTH = 2;
	private const ACTION_TITLE = 3;
	private const ACTION_STYLE = 4;
	private const FLAG_DARKEN_SCREEN = 0x01;

	/** @var array<int, true> by boss actor unique id */
	private array $shown = [];

	public function __construct(private readonly GameSession $session)
	{
	}

	public function show(int $bossId, string $title, float $health, bool $darken, BossBarColor $color, BossBarOverlay $overlay) : void
	{
		if (isset($this->shown[$bossId])) {
			$this->hide($bossId);
		}
		$this->shown[$bossId] = true;
		$this->session->sendPlay($this->writer($bossId, self::ACTION_ADD)
			->nbt(TextComponent::fromLegacy($title))
			->float($health)
			->varInt(self::toJavaColor($color))
			->varInt($overlay->value)
			->byte($darken ? self::FLAG_DARKEN_SCREEN : 0));
	}

	public function hide(int $bossId) : void
	{
		if (isset($this->shown[$bossId])) {
			unset($this->shown[$bossId]);
			$this->session->sendPlay($this->writer($bossId, self::ACTION_REMOVE));
		}
	}

	public function setHealth(int $bossId, float $health) : void
	{
		if (isset($this->shown[$bossId])) {
			$this->session->sendPlay($this->writer($bossId, self::ACTION_HEALTH)->float($health));
		}
	}

	public function setTitle(int $bossId, string $title) : void
	{
		if (isset($this->shown[$bossId])) {
			$this->session->sendPlay($this->writer($bossId, self::ACTION_TITLE)->nbt(TextComponent::fromLegacy($title)));
		}
	}

	public function setStyle(int $bossId, BossBarColor $color, BossBarOverlay $overlay) : void
	{
		if (isset($this->shown[$bossId])) {
			$this->session->sendPlay($this->writer($bossId, self::ACTION_STYLE)->varInt(self::toJavaColor($color))->varInt($overlay->value));
		}
	}

	private function writer(int $bossId, int $action) : PacketWriter
	{
		return (new PacketWriter(JavaProtocol::PLAY_C_BOSS_EVENT))->uuid(self::toUuid($bossId))->varInt($action);
	}

	private static function toUuid(int $bossId) : UuidInterface
	{
		return Uuid::uuid3(Uuid::NAMESPACE_OID, 'flick:boss:' . $bossId);
	}

	/**
	 * Java has the same colours in the same order, minus rebecca purple, and white sits one lower.
	 */
	private static function toJavaColor(BossBarColor $color) : int
	{
		return match ($color) {
			BossBarColor::REBECCA_PURPLE => BossBarColor::PURPLE->value,
			BossBarColor::WHITE => 6,
			default => $color->value,
		};
	}
}
