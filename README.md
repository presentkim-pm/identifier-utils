<!-- PROJECT BADGES -->
<div align="center">

[![Packagist][packagist-badge]][packagist-url]
[![CI][ci-badge]][ci-url]
[![Stars][stars-badge]][stars-url]
[![License][license-badge]][license-url]

</div>


<!-- PROJECT LOGO -->
<br />
<div align="center">
  <h3>identifier-utils</h3>
  <p align="center">
    Register custom items and entities by string identifier on PocketMine-MP 5.

[Packagist][packagist-url] · [Changelog](CHANGELOG.md) · [Report a bug][issues-url] · [Request a feature][issues-url]

  </p>
</div>

-----

## 🌟 Why identifier-utils?

Registering a custom item on PocketMine-MP 5 means touching four separate places. This library does it in one call.

- **`StringToItemParser`** : `/give myplugin:ruby` and `/give ruby` work
- **`GlobalItemDataHandlers`** : the item can be saved in worlds / inventories and sent in network item stacks
- **Item type dictionary** : the client's item registry gets the item, with its component data
- **Creative inventory** : optional

-----

## 📦 Installation

```sh
composer require presentkim/identifier-utils
```

| Requirement | Version                                                           |
|-------------|-------------------------------------------------------------------|
| Server      | [axolotl-pm/PocketMine-MP][axolotl-url] (fork of PocketMine-MP 5) |
| PHP         | **8.4** or newer                                                  |

> The Poggit virion for the old numeric id system is kept on the [`legacy/pmmp-5.44`][legacy-url] branch
> (no longer maintained).

-----

## 🚀 Quick start

```php
use kim\present\utils\identifier\IdentifierUtils;
use pocketmine\inventory\CreativeCategory;
use pocketmine\item\Item;
use pocketmine\item\ItemIdentifier;

// In onEnable(), before any player logs in
IdentifierUtils::registerItem(
    "myplugin:ruby",
    static fn(ItemIdentifier $id) : Item => new Item($id, "Ruby"),
    creativeCategory: CreativeCategory::ITEMS,
    aliases: ["red gem"]
);

IdentifierUtils::registerEntity("myplugin:ghost");
```

The factory receives the `ItemIdentifier` allocated with `ItemTypeIds::newId()` and must build the item with it.
A custom `Item` subclass works the same way. Pass `components` (the `components` compound of a custom item, with
`item_properties`, `minecraft:icon`, ...) to describe the item to the client. When omitted a minimal one is generated.

-----

## 📖 API reference

| Method                                                   | Description                                                                |
|----------------------------------------------------------|----------------------------------------------------------------------------|
| `registerItem(string, Closure, ?CompoundTag, ?CreativeCategory, array) : Item` | Register a custom item everywhere, returns the item |
| `registerEntity(string $stringId) : void`                | Add an entity identifier to the `AvailableActorIdentifiersPacket` cache    |
| `nextItemRuntimeId(?ItemTypeDictionary) : int`           | A network runtime id that is not in the item type dictionary               |
| `addToItemTypeDictionary(ItemTypeDictionary, ItemTypeEntry...) : void` | Add entries to a dictionary                                  |
| `removeNamespace(string $stringId) : string`             | `minecraft:diamond` => `diamond`                                           |

### Notes

- Call `registerItem()` and `registerEntity()` before players log in: the client receives the item registry and the
  actor identifiers once, while logging in. Already online players do not see later registrations.
- `ItemTypeDictionary` is `final` and has no mutator, while `TypeConverter` and `ItemTranslator` share one instance.
  `addToItemTypeDictionary()` therefore calls the public constructor of that instance again with the extended entry
  list. No reflection is used. If the server ever makes those properties `readonly`, this throws an `Error`
  instead of failing silently.

-----

## 🧪 Development

```sh
composer install --ignore-platform-req='ext-*'
composer test
```

-----

## 📄 License

Distributed under the **LGPL-3.0** License. See [LICENSE][license-url] for more information.


[packagist-badge]: https://img.shields.io/packagist/v/presentkim/identifier-utils.svg?style=for-the-badge

[packagist-url]: https://packagist.org/packages/presentkim/identifier-utils

[ci-badge]: https://img.shields.io/github/actions/workflow/status/presentkim-pm/identifier-utils/ci.yml?branch=main&style=for-the-badge

[ci-url]: https://github.com/presentkim-pm/identifier-utils/actions/workflows/ci.yml

[stars-badge]: https://img.shields.io/github/stars/presentkim-pm/identifier-utils.svg?style=for-the-badge

[license-badge]: https://img.shields.io/github/license/presentkim-pm/identifier-utils.svg?style=for-the-badge

[stars-url]: https://github.com/presentkim-pm/identifier-utils/stargazers

[issues-url]: https://github.com/presentkim-pm/identifier-utils/issues

[license-url]: https://github.com/presentkim-pm/identifier-utils/blob/main/LICENSE

[legacy-url]: https://github.com/presentkim-pm/identifier-utils/tree/legacy/pmmp-5.44

[axolotl-url]: https://github.com/axolotl-pm/PocketMine-MP
