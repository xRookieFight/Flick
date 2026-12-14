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

use pocketmine\nbt\BigEndianNbtSerializer;
use pocketmine\nbt\tag\Tag;
use Ramsey\Uuid\UuidInterface;
use function chr;
use function count;
use function pack;
use function strlen;

/**
 * Builds one Java Edition packet, starting with its id.
 */
final class PacketWriter
{
	private string $buffer;

	public function __construct(int $packetId)
	{
		$this->buffer = VarInt::write($packetId);
	}

	public function getData() : string
	{
		return $this->buffer;
	}

	public function put(string $bytes) : self
	{
		$this->buffer .= $bytes;

		return $this;
	}

	public function varInt(int $value) : self
	{
		$this->buffer .= VarInt::write($value);

		return $this;
	}

	public function varLong(int $value) : self
	{
		$this->buffer .= VarInt::writeLong($value);

		return $this;
	}

	public function bool(bool $value) : self
	{
		$this->buffer .= $value ? "\x01" : "\x00";

		return $this;
	}

	public function byte(int $value) : self
	{
		$this->buffer .= chr($value & 0xff);

		return $this;
	}

	public function short(int $value) : self
	{
		$this->buffer .= pack('n', $value & 0xffff);

		return $this;
	}

	public function int(int $value) : self
	{
		$this->buffer .= pack('N', $value & 0xffffffff);

		return $this;
	}

	public function long(int $value) : self
	{
		$this->buffer .= pack('J', $value);

		return $this;
	}

	public function float(float $value) : self
	{
		$this->buffer .= pack('G', $value);

		return $this;
	}

	public function double(float $value) : self
	{
		$this->buffer .= pack('E', $value);

		return $this;
	}

	public function string(string $value) : self
	{
		$this->buffer .= VarInt::write(strlen($value)) . $value;

		return $this;
	}

	public function byteArray(string $value) : self
	{
		return $this->string($value);
	}

	/**
	 * @param string[] $values
	 */
	public function stringArray(array $values) : self
	{
		$this->varInt(count($values));
		foreach ($values as $value) {
			$this->string($value);
		}

		return $this;
	}

	/**
	 * @param int[] $values
	 */
	public function varIntArray(array $values) : self
	{
		$this->varInt(count($values));
		foreach ($values as $value) {
			$this->varInt($value);
		}

		return $this;
	}

	public function uuid(UuidInterface $uuid) : self
	{
		$this->buffer .= $uuid->getBytes();

		return $this;
	}

	public function position(int $x, int $y, int $z) : self
	{
		return $this->long((($x & 0x3ffffff) << 38) | (($z & 0x3ffffff) << 12) | ($y & 0xfff));
	}

	public function angle(float $degrees) : self
	{
		return $this->byte((int) ($degrees * 256 / 360));
	}

	/**
	 * Null writes TAG_End, which the client reads as "no tag".
	 */
	public function nbt(?Tag $tag) : self
	{
		if ($tag === null) {
			$this->buffer .= "\x00";

			return $this;
		}
		$this->buffer .= chr($tag->getType()) . (new BigEndianNbtSerializer())->writeHeadless($tag);

		return $this;
	}
}
