<?php

namespace App\Services\Orders\Fulfilment;

use RuntimeException;

/**
 * Odmowa realizacji pozycji zamówienia — rzuca realizator (`OrderItemFulfiller`). Wycofuje transakcję realizacji
 * w całości; `OrderFulfilment` oznacza potem zamówienie jako `Failed` z tym powodem w dzienniku (R118).
 */
final class OrderItemRefused extends RuntimeException {}
