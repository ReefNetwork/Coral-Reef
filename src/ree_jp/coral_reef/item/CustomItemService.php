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

namespace ree_jp\coral_reef\item;

use pocketmine\item\Item;
use pocketmine\item\VanillaItems;

class CustomItemService
{
    const DOCS_BOOK_TAG = "reef_docs_book";

    static function get(): Item
    {
        $item = VanillaItems::BOOK();
        $item->setCustomName("説明");
        $nbt = $item->getNamedTag();
        $nbt->setByte(self::DOCS_BOOK_TAG, 1);
        $item->setNamedTag($nbt);
        return $item;
    }
}
