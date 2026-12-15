# Changelog

All notable changes to `blackpig-creatif/atelier` are documented in this file.

## v2.1.2 - 2026-12-15

### Changed

- Allow `blackpig-creatif/chambre-noir` ^3.0 alongside ^2.0. ChambreNoir 3.0 changes only its gallery models and resources (Truchement for translations, opt-in galleries), none of which Atelier 2 uses. Nothing else in this release.

## v2.1.1 - 2026-11-05

### Fixed

- Adding `AtelierPlugin` to more than one panel threw "A Tome with id 'atelier' is already registered". The Grimoire documentation Tome is now registered once in `AtelierServiceProvider` instead of once per panel in the plugin.

### Changed

- Added a test suite (previously none) and applied Pint formatting.
