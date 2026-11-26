<?php

namespace App\Exceptions;

use RuntimeException;

/** Pelanggaran aturan bisnis -> dipetakan ke respons JSON {ok:false, kode, pesan}. */
class BusinessException extends RuntimeException
{
    public function __construct(
        public readonly string $kode,
        string $pesan,
        public readonly int $http = 409,
        public readonly array $extra = []
    ) {
        parent::__construct($pesan);
    }
}
