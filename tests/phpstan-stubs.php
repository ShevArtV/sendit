<?php

// Классы соседних пакетов для статического анализа.

class miniShop2
{
    /** @var msCartInterface */
    public $cart;
    /** @var msOrderInterface */
    public $order;
    public $initialized = [];
    public function initialize(string $ctx = 'web', array $scriptProperties = []): bool {}
    public function formatPrice($price = 0) {}
    public function formatWeight($weight = 0) {}
    public function changeOrderStatus($order_id, $status_id) {}
}
interface msCartInterface
{
    public function get();
    public function set($cart = []);
    public function add($id, $count = 1, $options = []);
    public function clean();
    public function status($data = []);
}
interface msOrderInterface
{
    public function get();
}
class msOrder extends xPDOSimpleObject {}
class msOrderProduct extends xPDOSimpleObject {}
class msPayment extends xPDOSimpleObject {}
class pdoTools
{
    public function getChunk($name = '', array $properties = [], $fastMode = false) {}
}
class fiHooks
{
    /** @var array */
    public $config;
    public function addError($key, $value) {}
    public function getValue($key) {}
    public function getValues() {}
    public function setValue($key, $value) {}
    public function setValues($values) {}
}
class mxLogger
{
    public function __construct(modX $modx, array $config = []) {}
    public function log($tags, $level, $message, array $context = [], array $options = []) {}
}
