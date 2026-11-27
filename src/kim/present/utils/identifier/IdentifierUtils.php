<?php

/**
 *
 *  ____                           _   _  ___
 * |  _ \ _ __ ___  ___  ___ _ __ | |_| |/ (_)_ __ ___
 * | |_) | '__/ _ \/ __|/ _ \ '_ \| __| ' /| | '_ ` _ \
 * |  __/| | |  __/\__ \  __/ | | | |_| . \| | | | | | |
 * |_|   |_|  \___||___/\___|_| |_|\__|_|\_\_|_| |_| |_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author  PresentKim (debe3721@gmail.com)
 * @link    https://github.com/PresentKim
 * @license https://www.gnu.org/licenses/lgpl-3.0 LGPL-3.0 License
 *
 *   (\ /)
 *  ( . .) ♥
 *  c(")(")
 *
 * @noinspection PhpUnused
 * @noinspection SpellCheckingInspection
 */

declare(strict_types=1);

namespace kim\present\utils\identifier;

use OverflowException;
use pocketmine\data\bedrock\item\SavedItemData;
use pocketmine\inventory\CreativeCategory;
use pocketmine\inventory\CreativeInventory;
use pocketmine\item\Item;
use pocketmine\item\ItemIdentifier;
use pocketmine\item\ItemTypeIds;
use pocketmine\item\StringToItemParser;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\cache\StaticPacketCache;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\serializer\ItemTypeDictionary;
use pocketmine\network\mcpe\protocol\types\CacheableNbt;
use pocketmine\network\mcpe\protocol\types\ItemTypeEntry;
use pocketmine\world\format\io\GlobalItemDataHandlers;

use function array_key_exists;
use function strrpos;
use function substr;

/**
 * Helpers to register custom items and entities by their string identifier (PocketMine-MP 5 has no numeric ids).
 */
final class IdentifierUtils{
    /**
     * Value of {@link ItemTypeEntry::getVersion()} for items defined by components (custom items).
     * Vanilla entries of the item list use 2 ("none"); 1 means "data driven".
     */
    private const ITEM_VERSION_DATA_DRIVEN = 1;

    /** Runtime ids are searched from here up; it only moves forward, so ids handed out earlier are never reused. */
    private static int $itemRuntimeId = 1;

    private function __construct(){ }

    /**
     * Gets the next item runtime ID that is not registered in the item type dictionary yet.
     *
     * Note that an id returned here is only reserved by the cursor of this method, so use it for an entry you add
     * to the dictionary at once ({@link self::registerItem()} does that).
     *
     * @throws OverflowException
     */
    public static function nextItemRuntimeId(?ItemTypeDictionary $dictionary = null) : int{
        $dictionary ??= TypeConverter::getInstance()->getItemTypeDictionary();

        $used = [];
        foreach($dictionary->getEntries() as $entry){
            $used[$entry->getNumericId()] = true;
        }

        while(array_key_exists(self::$itemRuntimeId, $used)){
            self::$itemRuntimeId++;
        }
        if(self::$itemRuntimeId >= 0xffff){
            throw new OverflowException("There are no more item runtime ids available.");
        }
        return self::$itemRuntimeId++;
    }

    /**
     * Returns a namespace removed identifier.
     * ex) minecraft:diamond => diamond
     */
    public static function removeNamespace(string $stringId) : string{
        $position = strrpos($stringId, ":");
        return $position === false ? $stringId : substr($stringId, $position + 1);
    }

    /**
     * Registers a custom item under the string id, so that it can be used everywhere a vanilla item can:
     *  - allocates an item type id with {@link ItemTypeIds::newId()}
     *  - registers it in {@link StringToItemParser} (by the string id and, when free, by the id without namespace)
     *  - registers its serializer and deserializer in {@link GlobalItemDataHandlers} (world saves, network stacks)
     *  - adds it to the item type dictionary of the {@link TypeConverter}, which is what the client receives
     *    in the item registry, with the given component data
     *
     * This must be called before any player logs in (e.g. in onEnable() / onLoad()), since the client only learns
     * the item registry once, while logging in. Registering the same string id twice throws.
     *
     * @param string                             $stringId  ex) "myplugin:ruby"
     * @param \Closure(ItemIdentifier) : Item    $factory   creates a fresh item of the allocated type id
     * @param CompoundTag|null                   $components network component data of the item, the "components" tag
     *                                           with "item_properties" etc. When null a minimal one is generated.
     * @param CreativeCategory|null              $creativeCategory when given, the item is added to the creative inventory
     * @param string[]                           $aliases   extra {@link StringToItemParser} aliases
     *
     * @return Item the registered item (as created by the factory)
     */
    public static function registerItem(
        string $stringId,
        \Closure $factory,
        ?CompoundTag $components = null,
        ?CreativeCategory $creativeCategory = null,
        array $aliases = []
    ) : Item{
        $typeDictionary = TypeConverter::getInstance()->getItemTypeDictionary();
        $serializer = GlobalItemDataHandlers::getSerializer();
        $deserializer = GlobalItemDataHandlers::getDeserializer();

        if($deserializer->getDeserializerForId($stringId) !== null){
            throw new \InvalidArgumentException("Item \"$stringId\" is already registered");
        }
        foreach($typeDictionary->getEntries() as $entry){
            if($entry->getStringId() === $stringId){
                throw new \InvalidArgumentException("Item \"$stringId\" is already in the item type dictionary");
            }
        }

        $typeId = ItemTypeIds::newId();
        $makeItem = static fn() : Item => $factory(new ItemIdentifier($typeId));
        $item = $makeItem();
        if($item->getTypeId() !== $typeId){
            throw new \InvalidArgumentException("The factory must create an item with the given ItemIdentifier");
        }

        // String parser (/give, etc.)
        $parser = StringToItemParser::getInstance();
        $parser->register($stringId, $makeItem);
        $simpleId = self::removeNamespace($stringId);
        if($simpleId !== $stringId && $parser->parse($simpleId) === null){
            $parser->register($simpleId, $makeItem);
        }
        foreach($aliases as $alias){
            $parser->register($alias, $makeItem);
        }

        // Serializer / deserializer (saved data and network item stacks)
        $serializer->map($item, static fn() => new SavedItemData($stringId));
        $deserializer->map($stringId, static fn() => $makeItem());

        // Item type dictionary (item registry sent to the client)
        self::addToItemTypeDictionary($typeDictionary, new ItemTypeEntry(
            $stringId,
            self::nextItemRuntimeId($typeDictionary),
            true,
            self::ITEM_VERSION_DATA_DRIVEN,
            new CacheableNbt(CompoundTag::create()->setTag("components", $components ?? self::defaultComponents($item)))
        ));

        if($creativeCategory !== null){
            CreativeInventory::getInstance()->add($item, $creativeCategory);
        }

        return $item;
    }

    /**
     * Adds entries to the item type dictionary.
     *
     * ItemTypeDictionary is final and has no mutator, and the TypeConverter / ItemTranslator keep their own reference
     * to the one instance, so replacing the object is not possible without touching private state of several
     * classes. Instead the constructor of the existing instance is called again with the full entry list.
     * This only uses the public constructor, which rebuilds both lookup maps, so nothing depends on private property
     * names. It stops working only if the class turns its properties readonly (then an Error is thrown, not silent).
     */
    public static function addToItemTypeDictionary(ItemTypeDictionary $dictionary, ItemTypeEntry ...$entries) : void{
        $dictionary->__construct([...$dictionary->getEntries(), ...$entries]);
    }

    /**
     * Registers an entity identifier to the AvailableActorIdentifiers packet that is sent to every client.
     * Does nothing when the identifier is already listed.
     */
    public static function registerEntity(string $stringId) : void{
        $packet = StaticPacketCache::getInstance()->getAvailableActorIdentifiers();
        $identifiersNbt = $packet->identifiers->getRoot();
        if(!$identifiersNbt instanceof CompoundTag){
            throw new \UnexpectedValueException("The actor identifiers root must be a compound tag");
        }

        $idList = $identifiersNbt->getListTag("idlist");
        if($idList === null){
            throw new \UnexpectedValueException("The actor identifiers have no \"idlist\" tag");
        }
        foreach($idList->getValue() as $entry){
            if($entry instanceof CompoundTag && $entry->getString("id", "") === $stringId){
                return;
            }
        }

        $idList->push(CompoundTag::create()->setString("id", $stringId));
        // CacheableNbt caches the encoded bytes, so it has to be recreated
        $packet->identifiers = new CacheableNbt($identifiersNbt);
    }

    private static function defaultComponents(Item $item) : CompoundTag{
        return CompoundTag::create()
            ->setTag("item_properties", CompoundTag::create()
                ->setInt("max_stack_size", $item->getMaxStackSize())
            );
    }
}
