<?php

namespace Opencontent\Installer;


use eZDB;
use eZSiteAccess;
use Psr\Log\LoggerInterface;

class InstallerVars extends \ArrayObject
{
    public static $useExceptions = true;

    /**
     * @var Logger
     */
    private $logger;

    /**
     * @return Logger
     */
    public function getLogger()
    {
        return $this->logger;
    }

    /**
     * @param Logger $logger
     */
    public function setLogger(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    public function offsetSet($name, $value)
    {
        $value = $this->parseVarValue($value);

        $this->logger->debug(" -> $" . $name . ": $value");

        parent::offsetSet($name, $value);
    }

    public function filter($data)
    {
        $variables = $this->getArrayCopy();
        uksort($variables, function($a, $b){
            return strlen($b) - strlen($a);
        });
        foreach ($variables as $name => $value) {
            //$this->getLogger()->debug("Replace var $name with value $value");
            $data = str_replace('$' . $name, $value, $data);
        }
        return $data;
    }

    public function parseVarValue($value)
    {
        if (is_string($value)) {
            if (strpos($value, '::') !== false) {
                [$class, $method] = explode('::', $value);
                if (method_exists($class, $method)) {
                    $value = $class::{$method}();
                }else{
                    $this->getLogger()->error("$value not callable");
                }
            }

            if (strpos($value, 'env(') !== false) {
                $envVariable = substr($value, 4, -1);
                if (isset($_ENV[$envVariable])){
                    $value = $_ENV[$envVariable];
                }elseif (isset($_SERVER[$envVariable])){
                    $value = $_SERVER[$envVariable];
                }else{
                    $value = false;
                }
            }

            if (strpos($value, 'date(') !== false) {
                $dateFormat = substr($value, 5, -1);
                $value = '"' . date($dateFormat) . '"';
            }

            if (strpos($value, 'openpaini(') !== false) {
                $iniVariable = substr($value, 10, -1);
                [$group, $variable, $default] = explode(',', $iniVariable);
                $value = \OpenPAINI::variable($group, $variable, $default);
            }

            if (strpos($value, 'ini(') !== false) {
                $iniVariable = substr($value, 4, -1);
                [$group, $variable, $file] = explode(',', $iniVariable);
                $value = \eZINI::instance($file)->variable($group, $variable);
            }

            if (strpos($value, 'tag(') !== false) {
                $tagUrl = substr($value, 4, -1);
                $tag = \eZTagsObject::fetchByUrl($tagUrl);
                if ($tag instanceof \eZTagsObject){
                    $value = $tag->attribute('id');
                }else{
                    $this->getLogger()->warning("Tag $tagUrl not found");
                    $value = 0;
                }
            }

            if (strpos($value, 'tag_id_from_remote_id(') !== false) {
                $var = trim(substr($value, 22, -1));
                $tag = \eZTagsObject::fetchByRemoteID($var);
                if (!$tag instanceof \eZTagsObject) {
                    throw new \Exception("Tag with remote_id $var not found");
                }
                $value = $tag->attribute('id');
            }

            if (strpos($value, 'ezcrc32(') !== false) {
                $var = trim(substr($value, 8, -1));
                $value = \eZSys::ezcrc32($var);
            }

            if (strpos($value, 'classid(') !== false) {
                $var = trim(substr($value, 8, -1));
                $value = $this->classIDByIdentifier($var, true);
            }

            if (strpos($value, 'classattributeid(') !== false) {
                $parts = explode('lassattributeid(', $value);
                $rightParts = explode(')', $parts[1]);
                $var = trim(array_shift($rightParts));
                $expressionResult = $this->classAttributeIDByIdentifier($var, true);
                $value = trim(substr($parts[0], 0, -1)) . $expressionResult . implode(')', $rightParts);
            }

            if (strpos($value, 'classexists(') !== false) {
                $var = trim(substr($value, 12, -1));
                $value = $this->classIDByIdentifier($var) !== false;
            }

            if (strpos($value, 'classattributeexists(') !== false) {
                $parts = explode('lassattributeexists(', $value);
                $rightParts = explode(')', $parts[1]);
                $var = trim(array_shift($rightParts));
                $expressionResult = $this->classAttributeIDByIdentifier($var);
                $value = $expressionResult !== false;
            }

            if (strpos($value, 'classattributeid_list(') !== false) {
                $parts = explode('lassattributeid_list(', $value);
                $rightParts = explode(')', $parts[1]);
                $valuable = trim(array_shift($rightParts));
                $vars = explode(',', $valuable);
                $list = [];
                foreach ($vars as $var){
                    $id = $this->classAttributeIDByIdentifier(trim($var), true);
                    if ($id) $list[] = $id;
                }
                $expressionResult = implode(',', $list);
                $value = trim(substr($parts[0], 0, -1)) . $expressionResult . implode(')', $rightParts);
            }

            if (strpos($value, 'node_id_from_remote_id(') !== false) {
                $var = trim(substr($value, 23, -1));
                $object = \eZContentObject::fetchByRemoteID($var);
                if (!$object instanceof \eZContentObject){
                    throw new \Exception("Object with remote_id $var not found");
                }
                $value = $object->mainNode()->attribute('node_id');
            }

            if (strpos($value, 'node_id_or_null(') !== false) {
                // come node_id_from_remote_id ma tollerante (vedi path_string_from_remote_id)
                $var = trim(substr($value, 16, -1));
                $object = \eZContentObject::fetchByRemoteID($var);
                $node = $object instanceof \eZContentObject ? $object->mainNode() : null;
                if ($node instanceof \eZContentObjectTreeNode) {
                    $value = $node->attribute('node_id');
                } else {
                    $this->getLogger()->debug("Object or node with remote_id $var not found: node_id is null");
                    $value = null;
                }
            }

            if (strpos($value, 'path_string_from_remote_id(') !== false) {
                // come node_id_from_remote_id ma tollerante: se l'oggetto o il suo
                // nodo non esistono (es. pagina cancellata dall'ente) risolve a null
                // e chi consuma il valore (step role) lo scarta
                $var = trim(substr($value, 27, -1));
                $object = \eZContentObject::fetchByRemoteID($var);
                $node = $object instanceof \eZContentObject ? $object->mainNode() : null;
                if ($node instanceof \eZContentObjectTreeNode) {
                    $value = $node->attribute('path_string');
                } else {
                    $this->getLogger()->debug("Object or node with remote_id $var not found: path_string is null");
                    $value = null;
                }
            }

            if (strpos($value, 'is_content_missing(') !== false) {
                $var = trim(substr($value, 19, -1));
                $object = \eZContentObject::fetchByRemoteID($var);
                $value = !$object instanceof \eZContentObject;
            }

            if (strpos($value, 'content_exists(') !== false) {
                $var = trim(substr($value, 15, -1));
                $object = \eZContentObject::fetchByRemoteID($var);
                $value = $object instanceof \eZContentObject;
            }

            if (strpos($value, 'base64(') !== false) {
                $var = trim(substr($value, 7, -1));
                $value = base64_encode(file_get_contents($var));
            }

            if (strpos($value, 'has_module(') !== false) {
                $var = trim(substr($value, 11, -1));
                $value = Installer::getModuleVersion($var) !== null;
            }

            if (strpos($value, 'missing_module(') !== false) {
                $var = trim(substr($value, 15, -1));
                $value = Installer::getModuleVersion($var) === null;
            }

            if (strpos($value, 'site_name(') !== false) {
                $siteaccess = \eZSiteAccess::current();
                $siteaccessName = str_replace('_backend', '_frontend', $siteaccess['name']);
                $value = eZSiteAccess::getIni($siteaccessName)->variable('SiteSettings','SiteName');
            }

            if (strpos($value, 'site_url(') !== false) {
                $siteaccess = \eZSiteAccess::current();
                $siteaccessName = str_replace('_backend', '_frontend', $siteaccess['name']);
                $value = eZSiteAccess::getIni($siteaccessName)->variable('SiteSettings','SiteURL');
            }
        }

        return $value;
    }

    private function classIDByIdentifier(string $identifier, $throwException = false)
    {
        $db = \eZDB::instance();
        $identifier = $db->escapeString($identifier);
        $query = "SELECT id FROM ezcontentclass WHERE identifier = '$identifier' AND version=0";
        $row = $db->arrayQuery($query);
        if (empty($row[0]['id'])) {
            if ($throwException) {
                throw new \Exception("Class $identifier not found");
            }
            return false;
        }
        return (int)$row[0]['id'];
    }

    private function classAttributeIDByIdentifier(string $identifier)
    {
        $db = \eZDB::instance();
        [$classIdentifier, $attributeIdentifier] = explode('/', $identifier);
        $classIdentifier = $db->escapeString($classIdentifier);
        $attributeIdentifier = $db->escapeString($attributeIdentifier);
        $query = "SELECT 
                ezcontentclass_attribute.id as attribute_id, 
                ezcontentclass_attribute.identifier as attribute_identifier, 
                ezcontentclass.identifier as class_identifier
            FROM ezcontentclass_attribute, ezcontentclass
            WHERE ezcontentclass.id = ezcontentclass_attribute.contentclass_id
                AND ezcontentclass.identifier = '$classIdentifier'
                AND ezcontentclass_attribute.identifier = '$attributeIdentifier'";
        $row = $db->arrayQuery($query);
        if (empty($row[0]['attribute_id'])) {
            if ($throwException) {
                throw new \Exception("Attribute $identifier not found");
            }
            return false;
        }
        return (int)$row[0]['attribute_id'];
    }

    public function recursiveParseVarValue($value)
    {
        if (is_string($value)) {
            return $this->parseVarValue($value);
        }

        if (is_array($value)) {
            $copyValue = $value;
            foreach ($value as $key => $item){
                $copyValue[$key] = $this->recursiveParseVarValue($item);
            }
            return $copyValue;
        }

        return $value;
    }

    public function validate($data, $context = '')
    {
        if (is_string($data)){
            $dataString = $data;
        }else {
            $dataString = json_encode($data);
        }
        if (strpos($dataString, '$') !== false){
            $unknowVars = [];
            //@todo
            $tokens = explode(',', $dataString);
            foreach ($tokens as $temp_token){
                $retokens = explode(':', $temp_token);
                foreach ($retokens as $token) {
                    if (strpos($token, '$') !== false) {
                        $token = str_replace([',', '}', '{', '"', ']', '['], '', $token);
                        $unknowVars[] = $token;
                    }
                }
            }
            $errorMessage = "[$context] Unresolved variables: " . implode(', ', $unknowVars);
            if (self::$useExceptions === true){
                throw new \Exception($errorMessage);
            }elseif (self::$useExceptions === false){
                $this->getLogger()->error($errorMessage);
            }
        }
    }

}