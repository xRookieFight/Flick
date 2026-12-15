# Flick

Flick is an [AquaRelay](https://github.com/altayofficial/AquaRelay) plugin that lets Minecraft: Java Edition clients join the Bedrock Edition servers behind the proxy. Translation happens inside the proxy, so backend servers see a normal Bedrock player and need no changes.

Status: work in progress.

## Supported versions

* Java Edition 26.2 (protocol 776)
* Every Bedrock version AquaRelay accepts on the backend side

## Skins

Java clients only show skins Mojang signed. Java players keep their own skin for each other. Bedrock players show up as Steve or Alex unless bedrock-skins is turned on in the java section of the config, which looks up their skin through the [GeyserMC API](https://api.geysermc.org) by xuid. That API only knows players who joined a Geyser server before.

## Layout

Flick is split so more clients than Java Edition can be added later.

* flick\bedrock: the Bedrock side every edition shares. A virtual session inside the proxy, movement input and Bedrock chunk decoding.
* flick\edition\Edition: what an edition implements. Flick starts every edition whose config section is enabled.
* flick\java: Java Edition, with its network, protocol, mappings, session state and the translators between both protocols.

## Building

```
composer install
composer build
```

Copy build/Flick.phar into the plugins folder of AquaRelay.

## Tests

The tests load AquaRelay's classes from a checkout, by default ../../AquaRelay next to this repository. Point AQUARELAY_PATH somewhere else if needed.

```
AQUARELAY_PATH=/path/to/AquaRelay composer test
```

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Security issues go through [SECURITY.md](SECURITY.md).

## Credits

Mapping data and the knowledge of many Java packet layouts come from [ViaBedrock](https://github.com/RaphiMC/ViaBedrock) by RK_01 and contributors, which is GPL-3.0 as well.

## License

GPL-3.0, see LICENSE.
