<?php

/*
 * Platzhalter für die Teile von platforms-core, an denen das Modul hängt.
 *
 * Das Modul hängt nicht per Composer am Core – die Klassen kommen im Betrieb
 * aus der Wirts-App. Ohne sie ließen sich die Werkzeuge nicht testen, und die
 * sind die Schnittstelle, über die eine Aktion eingerichtet wird.
 *
 * Bewusst so knapp wie die Originale (platforms-core/src/Contracts). Die
 * Abfragen ohne Autoload sorgen dafür, dass die echten Klassen gewinnen,
 * sollten sie doch einmal geladen sein.
 */

namespace Platform\Core\Contracts {
    if (! interface_exists(ToolContract::class, false)) {
        interface ToolContract
        {
            public function getName(): string;
            public function getDescription(): string;
            public function getSchema(): array;
            public function execute(array $arguments, ToolContext $context): ToolResult;
        }
    }

    if (! interface_exists(ToolMetadataContract::class, false)) {
        interface ToolMetadataContract
        {
            public function getMetadata(): array;
        }
    }

    if (! class_exists(ToolContext::class, false)) {
        class ToolContext
        {
            public function __construct(
                public readonly \Illuminate\Contracts\Auth\Authenticatable $user,
                public readonly ?object $team = null,
                public readonly array $metadata = [],
            ) {
            }
        }
    }

    if (! class_exists(ToolResult::class, false)) {
        class ToolResult
        {
            public function __construct(
                public readonly bool $success,
                public readonly mixed $data = null,
                public readonly ?string $error = null,
                public readonly ?string $errorCode = null,
                public readonly array $metadata = [],
            ) {
            }

            public static function success(mixed $data = null, array $metadata = []): self
            {
                return new self(true, $data, null, null, $metadata);
            }

            public static function error(string $error, ?string $code = null, array $metadata = []): self
            {
                return new self(false, null, $error, $code, $metadata);
            }
        }
    }
}

namespace Platform\Core\Models {
    if (! class_exists(User::class, false)) {
        class User extends \Illuminate\Foundation\Auth\User
        {
            protected $table = 'users';

            protected $guarded = [];
        }
    }
}
