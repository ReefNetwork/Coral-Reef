<?php
/*
 *  CCCCC                        lll RRRRRR                 fff
 * CC    C  oooo  rr rr    aa aa lll RR   RR   eee    eee  ff
 * CC      oo  oo rrr  r  aa aaa lll RRRRRR  ee   e ee   e ffff
 * CC    C oo  oo rr     aa  aaa lll RR  RR  eeeee  eeeee  ff
 *  CCCCC   oooo  rr      aaa aa lll RR   RR  eeeee  eeeee ff
 *
 * Copyright (c) 2021-2021. Ree-jp(https://ree-jp.net)
 */

namespace ree_jp\coral_reef\account;

use Closure;
use JetBrains\PhpStorm\ArrayShape;
use pocketmine\item\Item;
use ree_jp\coral_reef\sql\mysql\SQLRepository;
use ree_jp\coral_reef\sql\SQLConst;
use ree_jp\stackstorage\api\ItemService;

class GiftData
{
    public string $from;
    public string $message;
    public int $expiry;
    public array $items = [];
    public array $receivedItems = [];
    public ?string $uniqueID;

    public function __construct(string $fromXuid, string $message, int $expiry, array $items, ?string $id = null, array $receivedItems = [])
    {
        $this->from = $fromXuid;
        $this->message = $message;
        $this->expiry = $expiry;
        $this->uniqueID = $id;
        $this->receivedItems = $receivedItems;

        foreach ($items as $item) {
            if ($item instanceof Item) {
                $checkItem = $item;
                $item = self::itemToJson($item);
            } else {
                $checkItem = ItemService::jsonToItem($item);
            }
            foreach ($this->items as $key => $jsonItem) {
                $storeItem = self::itemFromJson($jsonItem);
                if ($checkItem->equals($storeItem)) {
                    $this->items[$key] = self::itemToJson($storeItem->setCount($storeItem->getCount() + $checkItem->getCount()));
                    continue 2;
                }
            }
            $this->items[] = $item;
        }
    }

    // Reef: Item::jsonSerialize()/jsonDeserialize() were removed in PM5. New data is
    // stored via StackStorage's ItemService (NBT-based JSON), with a fallback to
    // Item::legacyJsonDeserialize() so gifts saved by the old PM4-era code still load.
    private static function itemToJson(Item $item): string
    {
        $json = ItemService::itemToJson($item);
        $count = $item->getCount();
        if ($count <= 1) return $json;
        $decoded = json_decode($json, true);
        if (!is_array($decoded) || !isset($decoded["Count"]["value"])) return $json;
        $decoded["Count"]["value"] = min($count, max(1, $item->getMaxStackSize()));
        return json_encode($decoded);
    }

    private static function itemFromJson(string $json): Item
    {
        try {
            return ItemService::jsonToItem($json);
        } catch (\Throwable) {
            return Item::legacyJsonDeserialize(json_decode($json, true));
        }
    }

    static function jsonDeserialize(array $arrayItems, ?string $id = null): GiftData
    {
        return new GiftData($arrayItems['from'], $arrayItems['message'], $arrayItems['expiry'], $arrayItems['items'], $id, $arrayItems['receivedItems']);
    }

    #[ArrayShape(['from' => "string", 'message' => "string", 'expiry' => "int", 'items' => "array", 'receivedItems' => "array"])]
    public function jsonSerialize(): array
    {
        return ['from' => $this->from, 'message' => $this->message, 'expiry' => $this->expiry, 'items' => $this->items, 'receivedItems' => $this->receivedItems];
    }

    public function getItems(): array
    {
        $items = [];
        foreach ($this->items as $jsonItem) {
            $items[] = self::itemFromJson($jsonItem);
        }
        return $items;
    }

    public function isMarkReceived($item): bool
    {
        if ($item instanceof Item) $item = self::itemToJson($item);
        if (!is_string($item)) return false;
        return in_array($item, $this->receivedItems);
    }

    public function markReceived(Item $item): bool
    {
        $jsonItem = self::itemToJson($item);
        if ($this->isMarkReceived($jsonItem)) return false;

        $this->receivedItems[] = $jsonItem;
        return true;
    }

    public function isExpired(): bool
    {
        return ($this->expiry - time()) < 0;
    }

    public function save(SQLRepository $repo, string $xuid, ?Closure $func, ?Closure $failure): void
    {
        if (is_null($this->uniqueID)) {
            $id = uniqid();
            // 同じidのギフトがないか確認
            $repo->getValue($xuid, SQLConst::TYPE_GIFT, $id, function (array $rows) use ($repo, $func, $failure, $id, $xuid) {
                $row = array_shift($rows);
                if (empty($row)) {
                    $repo->setValue($xuid, SQLConst::TYPE_GIFT, $id, json_encode($this), $func, $failure);
                } else $this->save($repo, $xuid, $func, $failure); // あったら最初からもう一回やる
            });
        } else {
            $repo->setValue($xuid, SQLConst::TYPE_GIFT, $this->uniqueID, json_encode($this), $func, $failure);
        }
    }
}
