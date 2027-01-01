<?php
/*
 *  CCCCC                        lll RRRRRR                 fff
 * CC    C  oooo  rr rr    aa aa lll RR   RR   eee    eee  ff
 * CC      oo  oo rrr  r  aa aaa lll RRRRRR  ee   e ee   e ffff
 * CC    C oo  oo rr     aa  aaa lll RR  RR  eeeee  eeeee  ff
 *  CCCCC   oooo  rr      aaa aa lll RR   RR  eeeee  eeeee ff
 *
 * Copyright (c) 2022. Ree-jp(https://ree-jp.net)
 */

namespace ree_jp\coral_reef\sql\model;

use pocketmine\color\Color;
use pocketmine\entity\effect\Effect;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\item\Item;
use pocketmine\lang\Translatable;
use pocketmine\player\Player;
use ree_jp\coral_reef\account\AccountStore;
use ree_jp\coral_reef\gatya\items\ReefItems;
use ree_jp\coral_reef\gatya\items\SpecialItemService;
use ree_jp\coral_reef\StoreHouse;
use ree_jp\stackstorage\api\ItemService;

class PlayerData
{
    /**
     * @param string $xuid
     * @param Item[] $inv
     * @param Item[] $armorInv
     * @param Item[] $offHandInv
     * @param Item[] $enderInv
     * @param EffectInstance[] $effects
     * @param int $health
     * @param float $hunger
     * @param int $xp
     */
    public function __construct(public string $xuid, public array $inv, public array $armorInv, public array $offHandInv,
                                public array  $enderInv, public array $effects, public int $health, public float $hunger, public int $xp)
    {
    }

    public function renewItems(StoreHouse $store, string $xuid): void
    {
        /** @var AccountStore $accountStore */
        $accountStore = $store->get(AccountStore::class);
        foreach ($this->inv as $key => $item) {
            $this->inv[$key] = $this->renew($item, $accountStore, $xuid);
        }
        foreach ($this->armorInv as $key => $item) {
            $this->armorInv[$key] = $this->renew($item, $accountStore, $xuid);
        }
        foreach ($this->enderInv as $key => $item) {
            $this->enderInv[$key] = $this->renew($item, $accountStore, $xuid);
        }
    }

    private function renew(Item $item, AccountStore $store, string $xuid): Item
    {
        $nbt = $item->getNamedTag();
        $renewed = SpecialItemService::getRenewItem($nbt->getString("owner", $xuid), $nbt->getString(ReefItems::REEF_SP_ITEM, "unknown"),
            (method_exists($item, 'getMeta') ? $item->getMeta() : 0), $item->getCount(), $store);
        if ($renewed != null) return $renewed;
        return $item;
    }

    static function create(Player $p): self
    {
        return new PlayerData($p->getXuid(), $p->getInventory()->getContents(), $p->getArmorInventory()->getContents(), $p->getOffHandInventory()->getContents(),
            $p->getEnderInventory()->getContents(), $p->getEffects()->all(), $p->getHealth(), $p->getHungerManager()->getFood(), $p->getXpManager()->getCurrentTotalXp());
    }

    static function jsonToItems(?string $json): array
    {
        if ($json == null) return [];
        $content = [];
        // MYU-TOLERANT: column may be double-encoded
        $decoded = json_decode($json, true);
        if (is_string($decoded)) { $decoded = json_decode($decoded, true); }
        if (!is_array($decoded)) return [];
        foreach ($decoded as $slot => $item) {
            $content[$slot] = self::itemFromJson($item);
        }
        return $content;
    }

    /**
     * @param Item[] $items
     */
    static function itemsToJson(array $items): string
    {
        $jsonBySlot = [];
        foreach ($items as $slot => $item) {
            $jsonBySlot[$slot] = self::itemToSlotJson($item);
        }
        return json_encode($jsonBySlot);
    }

    // Reef: ItemService::itemToJson() always canonicalises a stack to count=1 because StackStorage
    // keys its rows by that JSON. Inventory slots need the real count, so write it back into the
    // NBT "Count" tag (same shape as before -> older builds still read it correctly).
    private static function itemToSlotJson(Item $item): string
    {
        $json = ItemService::itemToJson($item);
        $count = $item->getCount();
        if ($count <= 1) return $json;
        $decoded = json_decode($json, true);
        if (!is_array($decoded) || !isset($decoded["Count"]["value"])) return $json;
        $decoded["Count"]["value"] = min($count, max(1, $item->getMaxStackSize()));
        return json_encode($decoded);
    }

    // Reef: Item::jsonSerialize()/jsonDeserialize() were removed in PM5. $item here is
    // already json_decode()d once (an array), either StackStorage's NBT-based shape
    // (re-encoded to a string for ItemService) or the old PM4-era shape (legacy fallback).
    private static function dumpUnparsed(string $raw, string $why): void
    {
        try {
            $dir = \pocketmine\Server::getInstance()->getDataPath() . 'plugin_data/CoralReef/';
            @mkdir($dir, 0777, true);
            @file_put_contents($dir . 'unparsed-items.jsonl',
                date('c') . "\t" . $why . "\t" . $raw . "\n", FILE_APPEND);
        } catch (\Throwable) {
        }
    }

    private static function itemFromJson(array|string $item): Item
    {
        // MYU-TOLERANT: never throw here, an exception kills the whole server.
        // Unparsable payloads are written to unparsed-items.jsonl before being dropped.
        $raw = is_string($item) ? $item : json_encode($item);
        if (is_string($item)) {
            $decoded = json_decode($item, true);
            if (!is_array($decoded)) {
                self::dumpUnparsed($raw, 'not-json');
                return \pocketmine\item\VanillaItems::AIR();
            }
            $item = $decoded;
        }
        try {
            return ItemService::jsonToItem(json_encode($item));
        } catch (\Throwable $e1) {
            try {
                return Item::legacyJsonDeserialize($item);
            } catch (\Throwable $e2) {
                self::dumpUnparsed($raw, 'unparsable:' . substr($e1->getMessage(), 0, 80));
                return \pocketmine\item\VanillaItems::AIR();
            }
        }
    }

    static function jsonToEffect(?string $json): array
    {
        if ($json == null) return [];
        $content = [];
        foreach (json_decode($json, true) as $effect) {
            $effectType = self::getEffect($effect["name"]);
            if ($effectType == null) continue;

            $content[] = new EffectInstance($effectType, $effect["duration"], $effect["amplifier"], $effect["visible"], $effect["ambient"],
                Color::fromARGB($effect["color"]));
        }
        return $content;
    }

    /**
     * @param EffectInstance[] $effects
     * @return string
     */
    static function effectToJson(array $effects): string
    {
        $array = [];
        foreach ($effects as $effect) {
            $name = $effect->getType()->getName();
            if ($name instanceof Translatable) $name = $name->getText();
            $array[] = ["name" => $name, "duration" => $effect->getDuration(), "amplifier" => $effect->getAmplifier(),
                "visible" => $effect->isVisible(), "ambient" => $effect->isAmbient(), "color" => $effect->getColor()->toARGB()];
        }
        return json_encode($array);
    }

    private static function getEffect(string $name): ?Effect
    {
        $all = VanillaEffects::getAll();
        foreach ($all as $effect) {
            $effectName = $effect->getName();
            if ($effectName instanceof Translatable) $effectName = $effectName->getText();
            if ($effectName == $name) return $effect;
        }
        return null;
    }
}
