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

namespace flick\tests\java\session;

use flick\java\session\Form;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use PHPUnit\Framework\TestCase;

final class FormTest extends TestCase
{
	public function testRejectsUnknownForms() : void
	{
		self::assertNull(Form::parse('nope'));
		self::assertNull(Form::parse('{"type":"other"}'));
	}

	public function testSimpleForm() : void
	{
		$form = Form::parse('{"type":"form","title":"Menu","content":"Pick","buttons":[{"text":"A"},{"text":"B"}]}');
		self::assertNotNull($form);
		$dialog = $form->toDialog('flick:form/3');
		self::assertSame('minecraft:multi_action', $dialog->getString('type'));
		$actions = $dialog->getListTag('actions');
		self::assertInstanceOf(ListTag::class, $actions);
		self::assertSame(2, $actions->count());
		$second = $actions->get(1);
		self::assertInstanceOf(CompoundTag::class, $second);
		self::assertSame('flick:form/3', $second->getCompoundTag('action')?->getString('id'));

		self::assertSame('1', $form->response(CompoundTag::create()->setInt('button_id', 1)));
		self::assertNull($form->response(CompoundTag::create()->setByte('exit', 1)));
	}

	public function testSimpleFormWithoutButtonsIsANotice() : void
	{
		$form = Form::parse('{"type":"form","title":"Info","content":"Hi","elements":[{"type":"label","text":"x"},{"type":"divider"}]}');
		self::assertNotNull($form);
		$dialog = $form->toDialog('flick:form/1');
		self::assertSame('minecraft:notice', $dialog->getString('type'));
		self::assertSame(2, $dialog->getListTag('body')?->count());
	}

	public function testModal() : void
	{
		$form = Form::parse('{"type":"modal","title":"Sure?","content":"Really","button1":"Yes","button2":"No"}');
		self::assertNotNull($form);
		self::assertSame('true', $form->response(CompoundTag::create()->setInt('button_id', 0)));
		self::assertSame('false', $form->response(CompoundTag::create()->setInt('button_id', 1)));
	}

	public function testCustomForm() : void
	{
		$form = Form::parse('{"type":"custom_form","title":"Settings","content":['
			. '{"type":"label","text":"Hello"},'
			. '{"type":"input","text":"Name","placeholder":"","default":"Steve"},'
			. '{"type":"toggle","text":"On","default":true},'
			. '{"type":"slider","text":"Volume","min":0,"max":10,"step":1,"default":5},'
			. '{"type":"dropdown","text":"Mode","options":["a","b"],"default":1},'
			. '{"type":"step_slider","text":"Size","steps":["s","m","l"],"default":0}'
			. ']}');
		self::assertNotNull($form);
		$dialog = $form->toDialog('flick:form/7');
		self::assertSame(5, $dialog->getListTag('inputs')?->count());
		self::assertSame(1, $dialog->getListTag('actions')?->count());

		$payload = CompoundTag::create()
			->setString('1', 'Alex')
			->setByte('2', 0)
			->setFloat('3', 7.0)
			->setString('4', '0')
			->setString('5', '2');
		self::assertSame('[null,"Alex",false,7.0,0,2]', $form->response($payload));
		self::assertSame('[null,"Steve",true,5.0,1,0]', $form->response(null));
		self::assertNull($form->response(CompoundTag::create()->setByte('exit', 1)));
	}
}
