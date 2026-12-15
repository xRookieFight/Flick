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
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\protocol\ModalFormResponsePacket;

/**
 * The form the Java client has open. A dialog can vanish without a click, say when a container opens over it, so a
 * new form replaces the old one instead of being turned down as busy like Bedrock does.
 */
final class FormTracker
{
	private const ACTION_PREFIX = 'flick:form/';
	private const INLINE_DIALOG = 0;

	private ?int $formId = null;
	private ?Form $form = null;

	public function __construct(private readonly GameSession $session)
	{
	}

	public function open(int $formId, string $json) : void
	{
		if ($this->formId !== null) {
			$this->session->getClient()->sendPacket(ModalFormResponsePacket::cancel($this->formId, ModalFormResponsePacket::CANCEL_REASON_CLOSED));
		}
		$this->formId = $this->form = null;
		$form = Form::parse($json);
		if ($form === null) {
			$this->session->getClient()->sendPacket(ModalFormResponsePacket::cancel($formId, ModalFormResponsePacket::CANCEL_REASON_CLOSED));
			return;
		}
		$this->formId = $formId;
		$this->form = $form;
		$this->session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_SHOW_DIALOG))
			->varInt(self::INLINE_DIALOG)
			->nbt($form->toDialog(self::ACTION_PREFIX . $formId)));
	}

	public function close() : void
	{
		if ($this->form !== null) {
			$this->formId = $this->form = null;
			$this->session->sendPlay(new PacketWriter(JavaProtocol::PLAY_C_CLEAR_DIALOG));
		}
	}

	public function onClick(string $actionId, ?CompoundTag $payload) : void
	{
		if ($this->form === null || $this->formId === null || $actionId !== self::ACTION_PREFIX . $this->formId) {
			return;
		}
		$formId = $this->formId;
		$response = $this->form->response($payload);
		$this->formId = $this->form = null;
		$this->session->getClient()->sendPacket($response === null
			? ModalFormResponsePacket::cancel($formId, ModalFormResponsePacket::CANCEL_REASON_CLOSED)
			: ModalFormResponsePacket::response($formId, $response));
	}
}
