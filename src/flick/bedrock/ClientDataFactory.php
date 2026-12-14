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

namespace flick\bedrock;

use aquarelay\utils\JWTUtils;
use Ramsey\Uuid\UuidInterface;
use function base64_encode;
use function json_encode;
use function random_int;
use function str_repeat;
use function strlen;
use const JSON_THROW_ON_ERROR;

/**
 * Builds the client data a Bedrock client puts in its login. Backends like PocketMine refuse logins with fields
 * missing, so all of them are there even if they mean nothing for a Java player.
 */
final class ClientDataFactory
{
	public const SKIN_WIDTH = 64;
	public const SKIN_HEIGHT = 64;

	/**
	 * @param string|null $skin raw RGBA, 64x64 or 64x32; null uses a plain default skin
	 *
	 * @return array<string, mixed>
	 */
	public static function create(string $username, UuidInterface $uuid, string $gameVersion, string $serverAddress, ?string $skin, bool $slim) : array
	{
		$skin ??= self::defaultSkin();
		$height = strlen($skin) === self::SKIN_WIDTH * 32 * 4 ? 32 : self::SKIN_HEIGHT;
		$geometry = $slim ? 'geometry.humanoid.customSlim' : 'geometry.humanoid.custom';

		return [
			'AnimatedImageData' => [],
			'ArmSize' => $slim ? 'slim' : 'wide',
			'CapeData' => '',
			'CapeId' => '',
			'CapeImageHeight' => 0,
			'CapeImageWidth' => 0,
			'CapeOnClassicSkin' => false,
			'ClientEditorConnectionIntent' => 0,
			'ClientIsEditorCapable' => false,
			'ClientRandomId' => random_int(0, PHP_INT_MAX),
			'CompatibleWithClientSideChunkGen' => false,
			'CurrentInputMode' => 1,
			'DefaultInputMode' => 1,
			'DeviceId' => $uuid->toString(),
			'DeviceModel' => 'Java Edition',
			'DeviceOS' => 7,
			'FilterProfanity' => false,
			'GameVersion' => $gameVersion,
			'GraphicsMode' => 1,
			'GuiScale' => 0,
			'IsEditorMode' => false,
			'IsPartyLeader' => false,
			'LanguageCode' => 'en_US',
			'MaxViewDistance' => 32,
			'MemoryTier' => 0,
			'OverrideSkin' => false,
			'PartyId' => '',
			'PersonaPieces' => [],
			'PersonaSkin' => false,
			'PieceTintColors' => [],
			'PlatformOfflineId' => '',
			'PlatformOnlineId' => '',
			'PlatformType' => 0,
			'PlayFabId' => '',
			'PremiumSkin' => false,
			'SelfSignedId' => $uuid->toString(),
			'ServerAddress' => $serverAddress,
			'SkinAnimationData' => '',
			'SkinColor' => '#0',
			'SkinData' => base64_encode($skin),
			'SkinGeometryData' => '',
			'SkinGeometryDataEngineVersion' => '',
			'SkinId' => $uuid->toString() . '.Custom',
			'SkinImageHeight' => $height,
			'SkinImageWidth' => self::SKIN_WIDTH,
			'SkinResourcePatch' => base64_encode(json_encode(['geometry' => ['default' => $geometry]], JSON_THROW_ON_ERROR)),
			'ThirdPartyName' => $username,
			'ThirdPartyNameOnly' => false,
			'TrustedSkin' => false,
			'UIProfile' => 0,
		];
	}

	/**
	 * The proxy re-signs the client data with its own key before a backend sees it, so the signature here only has to
	 * be well formed.
	 *
	 * @param array<string, mixed> $body
	 */
	public static function toJwt(array $body) : string
	{
		return JWTUtils::b64UrlEncode(json_encode(['alg' => 'ES384'], JSON_THROW_ON_ERROR))
			. '.' . JWTUtils::b64UrlEncode(json_encode($body, JSON_THROW_ON_ERROR))
			. '.' . JWTUtils::b64UrlEncode('unsigned');
	}

	/**
	 * Plain light gray, a fully transparent skin would make the player invisible.
	 */
	private static function defaultSkin() : string
	{
		return str_repeat("\x9a\x9a\x9a\xff", self::SKIN_WIDTH * self::SKIN_HEIGHT);
	}
}
