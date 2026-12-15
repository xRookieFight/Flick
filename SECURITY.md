# Security policy

## Supported versions

Only the latest release gets security fixes.

| Version | Supported |
| ------- | --------- |
| 0.1.x   | Yes       |

## Reporting a vulnerability

Please do not open a public issue for security problems. Report them privately through [GitHub security advisories](https://github.com/xRookieFight/Flick/security/advisories/new).

Useful things to include:

* what an attacker can do, for example crash the proxy, bypass authentication or read other players' data
* the steps or packets that trigger it
* the Flick, AquaRelay and backend versions you tested with

You should hear back within a week. Once a fix is out, the advisory is published with credit to the reporter unless you would rather stay anonymous.

## Scope

Flick accepts connections from untrusted Java clients, so anything a client can send that crashes the proxy, skips Mojang authentication when online-mode is on, or affects other players counts. Problems in AquaRelay itself or in the backend servers belong to those projects.
