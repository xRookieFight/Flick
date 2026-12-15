# Contributing to Flick

Thanks for helping out. Bug reports, fixes, mappings and new translations are all welcome.

## Reporting bugs and asking for features

Search the [issues](https://github.com/xRookieFight/Flick/issues) first, someone may have reported it already. Otherwise open one with the matching template. For bugs, the Flick and AquaRelay versions, the backend server and the proxy log around the problem help the most.

Security problems go through a [private advisory](https://github.com/xRookieFight/Flick/security/advisories/new) instead, see [SECURITY.md](SECURITY.md).

## Setting up

Flick runs inside AquaRelay and its tests load AquaRelay's classes, so you need both checkouts:

```
git clone https://github.com/altayofficial/AquaRelay
git clone https://github.com/xRookieFight/Flick
cd AquaRelay && composer install --ignore-platform-reqs && cd ..
cd Flick && composer install
```

By default the tests look for AquaRelay at ../../AquaRelay next to Flick. Point AQUARELAY_PATH at your checkout if it lives somewhere else:

```
AQUARELAY_PATH=/path/to/AquaRelay composer test
```

composer build writes build/Flick.phar, copy it into the plugins folder of an AquaRelay proxy to try it with a real Java Edition 26.2 client.

## Where things live

* src/flick/bedrock: the virtual Bedrock session every edition shares.
* src/flick/java/protocol: Java packet ids, reading and writing.
* src/flick/java/session: per player state, like inventory, entities, boss bars, scoreboards and forms.
* src/flick/java/translator: one class per packet, clientbound turns Bedrock packets into Java ones, serverbound the other way. New translators are registered in Translators.php.
* resources/java/mappings: generated tables. Do not edit them by hand, change tools/mappings/generate.php and run it against ViaBedrock and BedrockData.
* tools/testbot.php: a headless Java client for trying changes against a running proxy.

## Making changes

1. Fork the repository and branch off main, for example fix/chest-slots or feat/item-frames.
2. Match the code around you: tabs, strict types, final classes, short comments that only explain what the code can not.
3. Add tests where the existing setup allows it, and keep composer test passing.
4. Keep one purpose per commit. Commit titles are a single imperative line in sentence case, like "Show dropped items to Java players".
5. Open a pull request against main and fill in the template. Say what you tried in game and with which backend.

CI runs the syntax check, the tests and a build on every pull request.

## Releases

Maintainers bump the version in plugin.yml, add changelogs/X.Y.Z.md and push a tag named X.Y.Z. The release workflow builds Flick.phar and publishes it with the changelog.

## Code of conduct

Everyone taking part follows the [code of conduct](CODE_OF_CONDUCT.md).
