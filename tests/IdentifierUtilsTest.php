<?php

declare(strict_types=1);

namespace kim\present\utils\identifier\tests;

use kim\present\utils\identifier\IdentifierUtils;
use PHPUnit\Framework\TestCase;
use pocketmine\inventory\CreativeCategory;
use pocketmine\inventory\CreativeInventory;
use pocketmine\item\Item;
use pocketmine\item\ItemIdentifier;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\serializer\ItemTypeDictionary;
use pocketmine\network\mcpe\protocol\types\CacheableNbt;
use pocketmine\network\mcpe\protocol\types\ItemTypeEntry;
use pocketmine\network\mcpe\cache\StaticPacketCache;
use pocketmine\world\format\io\GlobalItemDataHandlers;

final class IdentifierUtilsTest extends TestCase{

    private static function factory() : \Closure{
        return static fn(ItemIdentifier $id) : Item => new RubyItem($id, "Ruby");
    }

    public function testRemoveNamespace() : void{
        self::assertSame("diamond", IdentifierUtils::removeNamespace("minecraft:diamond"));
        self::assertSame("ruby", IdentifierUtils::removeNamespace("a:b:ruby"));
        self::assertSame("ruby", IdentifierUtils::removeNamespace("ruby"));
    }

    public function testNextItemRuntimeIdSkipsRegisteredIds() : void{
        $entry = static fn(string $name, int $id) => new ItemTypeEntry($name, $id, false, 2, new CacheableNbt(new CompoundTag()));
        $dictionary = new ItemTypeDictionary([]);
        IdentifierUtils::addToItemTypeDictionary($dictionary, $entry("a:a", 1), $entry("a:b", 2));

        $first = IdentifierUtils::nextItemRuntimeId($dictionary);
        $second = IdentifierUtils::nextItemRuntimeId($dictionary);
        self::assertNotContains($first, [1, 2]);
        self::assertNotSame($first, $second);
        self::assertNotContains($second, [1, 2]);
    }

    public function testAddToItemTypeDictionaryKeepsExistingEntries() : void{
        $dictionary = TypeConverter::getInstance()->getItemTypeDictionary();
        $before = $dictionary->fromStringId("minecraft:apple");
        $count = count($dictionary->getEntries());

        $id = IdentifierUtils::nextItemRuntimeId();
        IdentifierUtils::addToItemTypeDictionary($dictionary, new ItemTypeEntry("test:added", $id, true, 1, new CacheableNbt(new CompoundTag())));

        self::assertSame($count + 1, count($dictionary->getEntries()));
        self::assertSame($before, $dictionary->fromStringId("minecraft:apple"));
        self::assertSame($id, $dictionary->fromStringId("test:added"));
        self::assertSame("test:added", $dictionary->fromIntId($id));
    }

    public function testRegisterItem() : void{
        $item = IdentifierUtils::registerItem("test:ruby", self::factory(), null, CreativeCategory::ITEMS, ["red gem"]);
        self::assertInstanceOf(RubyItem::class, $item);

        // string parser : full id, id without namespace and the extra alias
        $parser = StringToItemParser::getInstance();
        foreach(["test:ruby", "ruby", "red gem"] as $alias){
            $parsed = $parser->parse($alias);
            self::assertInstanceOf(RubyItem::class, $parsed, $alias);
            self::assertSame($item->getTypeId(), $parsed->getTypeId());
        }

        // serializer / deserializer
        $data = GlobalItemDataHandlers::getSerializer()->serializeType($item);
        self::assertSame("test:ruby", $data->getName());
        $back = GlobalItemDataHandlers::getDeserializer()->deserializeType($data);
        self::assertInstanceOf(RubyItem::class, $back);
        self::assertTrue($item->equals($back));

        // item type dictionary (the same object the translator uses)
        $converter = TypeConverter::getInstance();
        $dictionary = $converter->getItemTypeDictionary();
        $runtimeId = $dictionary->fromStringId("test:ruby");
        $entry = null;
        foreach($dictionary->getEntries() as $candidate){
            if($candidate->getStringId() === "test:ruby"){
                $entry = $candidate;
            }
        }
        self::assertNotNull($entry);
        self::assertTrue($entry->isComponentBased());
        self::assertSame($runtimeId, $entry->getNumericId());
        $maxStack = $entry->getComponentNbt()->getRoot()->getCompoundTag("components")?->getCompoundTag("item_properties")?->getInt("max_stack_size");
        self::assertSame($item->getMaxStackSize(), $maxStack);

        // network round trip
        $stack = $converter->coreItemStackToNet($item->setCount(3));
        self::assertSame($runtimeId, $stack->getId());
        $core = $converter->netItemStackToCore($stack);
        self::assertInstanceOf(RubyItem::class, $core);
        self::assertSame(3, $core->getCount());

        // creative inventory
        self::assertTrue(CreativeInventory::getInstance()->contains($item));
    }

    public function testRegisterItemTwiceThrows() : void{
        IdentifierUtils::registerItem("test:twice", self::factory());
        $this->expectException(\InvalidArgumentException::class);
        IdentifierUtils::registerItem("test:twice", self::factory());
    }

    public function testRegisterItemRejectsForeignTypeId() : void{
        $this->expectException(\InvalidArgumentException::class);
        IdentifierUtils::registerItem("test:foreign", static fn(ItemIdentifier $id) => VanillaItems::APPLE());
    }

    public function testVanillaItemsStillWork() : void{
        $converter = TypeConverter::getInstance();
        $apple = VanillaItems::APPLE();
        self::assertTrue($converter->netItemStackToCore($converter->coreItemStackToNet($apple))->equals($apple));
    }

    public function testRegisterEntity() : void{
        $packet = StaticPacketCache::getInstance()->getAvailableActorIdentifiers();
        $count = static fn() : int => count($packet->identifiers->getRoot()->getListTag("idlist")->getValue());
        $before = $count();

        IdentifierUtils::registerEntity("test:entity");
        IdentifierUtils::registerEntity("test:entity"); // duplicate is ignored

        self::assertSame($before + 1, $count());
        $ids = array_map(
            static fn($tag) => $tag->getString("id"),
            $packet->identifiers->getRoot()->getListTag("idlist")->getValue()
        );
        self::assertContains("test:entity", $ids);
        // the cached encoded NBT must contain the new id too
        self::assertStringContainsString("test:entity", $packet->identifiers->getEncodedNbt());
    }
}
