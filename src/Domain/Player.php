<?php

declare(strict_types=1);

namespace Domain;

final class Player
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        /** Ukryty gracz nie występuje w rankingu ani w formularzach; jego mecze zostają w historii. */
        public readonly bool $hidden = false,
    ) {
    }
}
