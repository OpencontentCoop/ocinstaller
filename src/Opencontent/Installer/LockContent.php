<?php

namespace Opencontent\Installer;

use eZContentObject;

/**
 * Porta in stato opencity_lock/locked una lista di contenuti, per remote id.
 *
 * Differenza rispetto a "lock: true" di content/contenttree: non crea né
 * aggiorna nulla, quindi non ricrea i contenuti che un ente ha cancellato; i
 * remote id che non esistono sul sito vengono contati e saltati.
 *
 * - type: lock
 *   remote_ids: [ <remote_id>, ... ]
 */
class LockContent extends AbstractStepInstaller implements InterfaceStepInstaller
{
    public function dryRun(): void
    {
        $this->logger->info("Lock " . count($this->getRemoteIds()) . " contents (dry run)");
    }

    public function install(): void
    {
        $remoteIds = $this->getRemoteIds();
        $locked = 0;
        $missing = 0;
        foreach ($remoteIds as $remoteId) {
            eZContentObject::clearCache();
            $object = eZContentObject::fetchByRemoteID($remoteId);
            if (!$object instanceof eZContentObject) {
                $missing++;
                $this->logger->debug(" - $remoteId not found, skipped");
                continue;
            }
            if ($this->lockContent($object)) {
                $locked++;
            } else {
                throw new \Exception("State group opencity_lock not found: install the state before locking contents");
            }
        }
        $this->logger->info("Locked $locked contents" . ($missing > 0 ? " ($missing remote ids not found, skipped)" : ''));
    }

    private function getRemoteIds(): array
    {
        $remoteIds = $this->step['remote_ids'] ?? [];
        if (!is_array($remoteIds)) {
            throw new \Exception("Step lock: remote_ids must be a list");
        }

        return array_values(array_unique(array_filter(array_map('strval', $remoteIds), function ($id) {
            return trim($id) !== '';
        })));
    }
}
