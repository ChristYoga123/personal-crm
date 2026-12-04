<?php

namespace App\Enums;

enum TestRunResult: string
{
    case Lulus = 'lulus';
    case Gagal = 'gagal';
    case TidakDapatDiotomasi = 'tidak_dapat_diotomasi';
}
