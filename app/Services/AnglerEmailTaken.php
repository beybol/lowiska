<?php

namespace App\Services;

use RuntimeException;

/**
 * Wędkarz wybrany z innego łowiska organizacji ma adres e-mail, którego w bieżącym łowisku używa już INNA osoba
 * (zadanie 063, R4). Zapis kończy się komunikatem, nie scaleniem — scalanie osób to etap 5.
 */
final class AnglerEmailTaken extends RuntimeException {}
