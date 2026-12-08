<?php

namespace App\Services\Payments;

use RuntimeException;

/**
 * Powiadomienie, którego sterownik nie przyjął: nieautentyczne (podpis) albo bez wymaganych pól. Nie zmienia
 * niczego i nie trafia do dziennika zdarzeń płatności.
 */
final class InvalidPaymentNotification extends RuntimeException {}
