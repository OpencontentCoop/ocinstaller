<?php

namespace Opencontent\Installer;

/**
 * Pulisce le limitazioni di una policy dopo la risoluzione delle variabili.
 *
 * Logica pura, nessuna dipendenza da eZ Publish.
 *
 * Una funzione variabile può risolvere a null (oggetto non presente sul sito,
 * es. path_string_from_remote_id) o a un valore vuoto/false: quei valori non
 * devono finire nella policy. Se una limitazione resta senza valori la policy
 * non si applicherebbe mai (eZ tratta la lista vuota come "nessuna
 * corrispondenza"), quindi si salta l'intera policy invece di salvare una
 * policy inerte.
 */
class PolicyLimitationFilter
{
    /**
     * @param array $limitations mappa identificatore limitazione => valore o lista di valori
     * @return array|null le limitazioni ripulite, oppure null se la policy va saltata
     */
    public static function filter(array $limitations): ?array
    {
        $result = [];
        foreach ($limitations as $identifier => $values) {
            if (!is_array($values)) {
                // limitazione scalare: invariata (anche 0 è un valore valido)
                $result[$identifier] = $values;
                continue;
            }

            $kept = [];
            foreach ($values as $value) {
                if ($value === null || $value === false || $value === '') {
                    continue;
                }
                $kept[] = $value;
            }

            if (count($values) > 0 && count($kept) === 0) {
                // aveva dei valori ma nessuno si è risolto: la policy non ha senso
                return null;
            }

            $result[$identifier] = count($values) === 0 ? $values : $kept;
        }

        return $result;
    }
}
