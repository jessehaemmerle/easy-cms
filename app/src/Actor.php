<?php
declare(strict_types=1);

namespace EasyCms;

/** Wer ändert etwas, und auf welchem Weg: von Hand im Admin-Bereich oder über Claude. */
final class Actor
{
    public function __construct(
        public readonly int $userId,
        public readonly string $role,
        public readonly string $source,
    ) {
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isClaude(): bool
    {
        return $this->source === 'claude';
    }

    public function requireAdmin(): void
    {
        if (!$this->isAdmin()) {
            throw new Forbidden(t('Das dürfen nur Administratoren.'));
        }
    }

    public function requireHuman(): void
    {
        if ($this->isClaude()) {
            throw new Forbidden(t('Das geht nur von Hand im Admin-Bereich, nicht über Claude.'));
        }
    }
}
