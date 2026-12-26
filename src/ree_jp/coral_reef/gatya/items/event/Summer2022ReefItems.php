<?php
/*
 *  CCCCC                        lll RRRRRR                 fff
 * CC    C  oooo  rr rr    aa aa lll RR   RR   eee    eee  ff
 * CC      oo  oo rrr  r  aa aaa lll RRRRRR  ee   e ee   e ffff
 * CC    C oo  oo rr     aa  aaa lll RR  RR  eeeee  eeeee  ff
 *  CCCCC   oooo  rr      aaa aa lll RR   RR  eeeee  eeeee ff
 *
 * Copyright (c) 2021. Ree-jp(https://ree-jp.net)
 */

namespace ree_jp\coral_reef\gatya\items\event;

use pocketmine\inventory\CreativeInventory;
use pocketmine\item\Durable;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\VanillaEnchantments;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\utils\AssumptionFailedError;
use pocketmine\utils\TextFormat;
use ree_jp\coral_reef\gatya\items\ReefItems;
use ree_jp\coral_reef\skill\TreeBreakService;

class Summer2022ReefItems extends ReefItems
{
    const PICKAXE = "reef_seichi_2022summer_pickaxe";
    const SHOVEL = "reef_seichi_2022summer_shovel";
    const AXE = "reef_seichi_2022summer_axe";
    const HOE = "reef_seichi_2022summer_hoe";

    static function registerItems(): void
    {
        foreach ([self::PICKAXE, self::SHOVEL, self::AXE, self::HOE] as $key) {
            CreativeInventory::getInstance()->add(self::getItem(0, $key));
        }
    }

    static function getItem(string $xuid, string $type, int $durable = 0): ?Item
    {
        switch ($type) {
            case self::PICKAXE:
                $item = StringToItemParser::getInstance()->parse("reef_seichi_2022summer_pickaxe") ?? throw new AssumptionFailedError("Custom item reef_seichi_2022summer_pickaxe is not registered");
                $nbt = $item->getNamedTag();
                $nbt->setString(self::REEF_SP_ITEM, self::PICKAXE);
                $item->setNamedTag($nbt);
                $item->setCustomName(TextFormat::BLUE . "Summer" . TextFormat::LIGHT_PURPLE . "2022" .
                    TextFormat::GREEN . "Reef" . TextFormat::GOLD . "Pickaxe");
                $item->addEnchantment(new EnchantmentInstance(VanillaEnchantments::EFFICIENCY(), 10));
                $item->addEnchantment(new EnchantmentInstance(VanillaEnchantments::SILK_TOUCH(), 10));
                break;
            case self::SHOVEL:
                $item = StringToItemParser::getInstance()->parse("reef_seichi_2022summer_shovel") ?? throw new AssumptionFailedError("Custom item reef_seichi_2022summer_shovel is not registered");
                $nbt = $item->getNamedTag();
                $nbt->setString(self::REEF_SP_ITEM, self::SHOVEL);
                $item->setNamedTag($nbt);
                $item->setCustomName(TextFormat::BLUE . "Summer" . TextFormat::LIGHT_PURPLE . "2022" .
                    TextFormat::GREEN . "Reef" . TextFormat::GOLD . "Shovel");
                $item->addEnchantment(new EnchantmentInstance(VanillaEnchantments::EFFICIENCY(), 10));
                $item->addEnchantment(new EnchantmentInstance(VanillaEnchantments::SILK_TOUCH(), 10));
                break;
            case self::AXE:
                $item = StringToItemParser::getInstance()->parse("reef_seichi_2022summer_axe") ?? throw new AssumptionFailedError("Custom item reef_seichi_2022summer_axe is not registered");
                $nbt = $item->getNamedTag();
                $nbt->setString(self::REEF_SP_ITEM, self::AXE);
                $nbt->setByte(TreeBreakService::TREE_CUT, 1);
                $item->setNamedTag($nbt);
                $item->setCustomName(TextFormat::BLUE . "Summer" . TextFormat::LIGHT_PURPLE . "2022" .
                    TextFormat::GREEN . "Reef" . TextFormat::GOLD . "Axe");
                $item->addEnchantment(new EnchantmentInstance(VanillaEnchantments::EFFICIENCY(), 10));
                $item->addEnchantment(new EnchantmentInstance(VanillaEnchantments::SILK_TOUCH(), 10));
                $item->setLore(["スキル発動時:木を一括破壊します"]);
                break;
            case self::HOE:
                $item = StringToItemParser::getInstance()->parse("reef_seichi_2022summer_hoe") ?? throw new AssumptionFailedError("Custom item reef_seichi_2022summer_hoe is not registered");
                $nbt = $item->getNamedTag();
                $nbt->setString(self::REEF_SP_ITEM, self::HOE);
                $item->setNamedTag($nbt);
                $item->setCustomName(TextFormat::BLUE . "Summer" . TextFormat::LIGHT_PURPLE . "2022" .
                    TextFormat::GREEN . "Reef" . TextFormat::GOLD . "Hoe");
                $item->addEnchantment(new EnchantmentInstance(VanillaEnchantments::EFFICIENCY(), 10));
                $item->addEnchantment(new EnchantmentInstance(VanillaEnchantments::SILK_TOUCH(), 10));
                break;
            default:
                return null;
        }
        if (!$item instanceof Durable) return null;

        $item->setUnbreakable();
        $nbt = $item->getNamedTag();
        $nbt->setString("owner", $xuid);
        $item->setNamedTag($nbt);

        return $item;
    }
}
