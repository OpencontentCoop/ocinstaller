<?php

namespace Opencontent\Installer;

use eZRole;
use Opencontent\Installer\Dumper\Tool;
use Opencontent\Installer\Serializer\RoleSerializer;

class Role extends AbstractStepInstaller implements InterfaceStepInstaller
{
    public function dryRun(): void
    {
        $identifier = $this->step['identifier'];
        $loadPolicies = isset($this->step['load_policies']) ? $this->step['load_policies'] : true;
        $name = $identifier;
        if ($loadPolicies) {
            $roleDefinition = $this->ioTools->getJsonContents("roles/{$identifier}.yml");
            $name = $roleDefinition['name'];
        }
        $roleIdentifier = Tool::slugize($name);

        $this->logger->info("Install role " . $identifier);
        $this->installerVars['role_' . $roleIdentifier] = 0;
    }

    public function install(): void
    {
        $identifier = $this->step['identifier'];
        $loadPolicies = isset($this->step['load_policies']) ? $this->step['load_policies'] : true;
        if ($loadPolicies) {
            $roleDefinition = $this->ioTools->getJsonContents("roles/{$identifier}.yml");

            $this->logger->info("Install role " . $identifier);

            $name = $roleDefinition['name'];
            $serializer = new RoleSerializer();
            $role = $serializer->unserialize($roleDefinition);
        } else {
            $name = $this->step['identifier'];
            $roleDefinition = ['policies' => []];
            $role = eZRole::fetchByName($name);
            $this->logger->info("Load role " . $name);
        }

        if (!$role instanceof eZRole) {
            $role = eZRole::create($name);
            $role->store();
        } elseif ($loadPolicies) {
            $role->removePolicies();
        }

        foreach ($roleDefinition['policies'] as $policy) {
            foreach ($policy['Limitation'] as $index => $limitation) {
                $policy['Limitation'][$index] = $this->parseVars($limitation);
            }

            // i valori che non si risolvono (es. path_string_from_remote_id di una
            // pagina cancellata dall'ente) non entrano nella policy; se una
            // limitazione resta senza valori la policy viene saltata
            $limitations = PolicyLimitationFilter::filter($policy['Limitation']);
            if ($limitations === null) {
                $this->logger->warning(
                    " - policy {$policy['ModuleName']}/{$policy['FunctionName']} saltata: "
                    . "una limitazione non ha valori risolti"
                );
                continue;
            }

            $role->appendPolicy($policy['ModuleName'], $policy['FunctionName'], $limitations);
        }

        $roleIdentifier = Tool::slugize($name);
        $this->installerVars['role_' . $roleIdentifier] = $role->attribute('id');

        if (isset($this->step['apply_to'])) {
            foreach ($this->step['apply_to'] as $userId) {
                $this->logger->info(" - assign to $userId");
                if (!is_numeric($userId)) {
                    $object = \eZContentObject::fetchByRemoteID($userId);
                    if ($object instanceof \eZContentObject) {
                        $userId = $object->attribute('id');
                    }
                }
                $role->assignToUser($userId);
            }
        }

        if (isset($this->step['remove_from'])) {
            foreach ($this->step['remove_from'] as $userId) {
                $this->logger->info(" - remove from $userId");
                if (!is_numeric($userId)) {
                    $object = \eZContentObject::fetchByRemoteID($userId);
                    if ($object instanceof \eZContentObject) {
                        $userId = $object->attribute('id');
                    }
                }
                $role->removeUserAssignment($userId);
            }
        }
    }

    private function parseVars($item)
    {
        if (is_array($item)) {
            foreach ($item as $index => $i) {
                $item[$index] = $this->parseVars($i);
            }

            return $item;
        }

        return $this->installerVars->parseVarValue($item);
    }
}