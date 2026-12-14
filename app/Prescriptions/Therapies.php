<?php

namespace App\Prescriptions;

/**
 * The therapies a protocol can include. A "Therapies" protocol item takes
 * its name from this list.
 */
final class Therapies
{
    /**
     * @var array<int, string>
     */
    public const ALL = [
        'HBOT',
        'IHHT',
        'Red light',
        'NIR',
        'FIR sauna',
        'IV therapy',
        'TPE',
        'MAHT',
        'EBOO',
        'Shock wave',
        'Laser',
        'Kegels chair',
        'Lymphatic drainage',
        'Sound healing',
        'Low level light',
    ];
}
