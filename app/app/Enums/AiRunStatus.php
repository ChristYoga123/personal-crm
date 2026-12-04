<?php

namespace App\Enums;

enum AiRunStatus: string
{
    case Berhasil = 'berhasil';
    case Gagal = 'gagal';
    case Timeout = 'timeout';
}
