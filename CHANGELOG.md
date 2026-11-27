# Changelog

## 2.0.0 (2026-11-27)

The Poggit virion version for PocketMine-MP API 4 (numeric item ids) is kept on the
[`legacy/pmmp-5.44`](https://github.com/presentkim-pm/identifier-utils/tree/legacy/pmmp-5.44) branch.

### ⚠️ Breaking changes
- Rewritten for the PocketMine-MP 5 string identifier system. Numeric item / block ids and metadata no longer exist,
  so `registerItem(string $stringId, int $legacyId, int $legacyMeta = -1)` is replaced by
  `registerItem(string $stringId, \Closure $factory, ?CompoundTag $components = null, ?CreativeCategory $creativeCategory = null, array $aliases = []) : Item`.
- Targets [axolotl-pm/PocketMine-MP](https://github.com/axolotl-pm/PocketMine-MP) `5.51` and **PHP 8.4+**.
- Distributed with Composer: the Poggit virion files (`virion.yml`) are removed.
- `LegacyStringToItemParser` and `ItemTranslator` mappings are gone along with legacy ids.

### ✨ Features
- `registerItem()` allocates `ItemTypeIds::newId()`, registers the item in `StringToItemParser`, the global item
  serializer / deserializer and the `TypeConverter` item type dictionary (with component data), and optionally adds it
  to the creative inventory.
- `addToItemTypeDictionary()` : add entries to the (immutable-looking) `ItemTypeDictionary`.

### 🐛 Fixes
- `removeNamespace()` cut the first character of an id without a namespace (`ruby` -> `uby`).
- `registerEntity()` no longer adds an identifier twice.
- `nextItemRuntimeId()` picks an id that is not in the item type dictionary (it used the removed `ItemTranslator` maps).

### 🧪 Tests
- PHPUnit tests (dictionary registration, string parser, serializer / network round trip, entity identifiers) and
  GitHub Actions CI on PHP 8.4 / 8.5.
