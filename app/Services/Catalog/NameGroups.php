<?php

namespace App\Services\Catalog;

/**
 * Datenbanken bzw. Schemas im Navigator nach gemeinsamem Namensanfang zusammenfassen — wie phpMyAdmin
 * (`NavigationTreeEnableGrouping` mit dem Trennzeichen `_`): eine Ebene, der Anfang bis zum ersten Trennzeichen.
 * Eine Gruppe entsteht erst ab zwei Namen; ein Name ohne Trennzeichen gehört zur Gruppe gleichen Namens
 * (`fristo` zu `fristo_testing`). Fielen alle Namen in eine einzige Gruppe, bliebe nur ein Klick mehr — dann bleibt
 * die Liste flach.
 */
final class NameGroups
{
    public const string SEPARATOR = '_';

    /**
     * @param  list<string>  $names  in der Reihenfolge der Anzeige
     * @return list<array{group: string|null, names: list<string>}> Gruppen und einzelne Namen in der Reihenfolge
     *                                                              ihres ersten Namens
     */
    public static function of(array $names): array
    {
        /** @var array<string, list<string>> $byPrefix */
        $byPrefix = [];

        foreach ($names as $name) {
            $byPrefix[self::prefix($name)][] = $name;
        }

        if (count($byPrefix) === 1) {
            return array_map(fn (string $name): array => ['group' => null, 'names' => [$name]], $names);
        }

        $entries = [];

        foreach ($byPrefix as $prefix => $members) {
            if (count($members) > 1) {
                $entries[] = ['group' => (string) $prefix, 'names' => $members];

                continue;
            }

            $entries[] = ['group' => null, 'names' => $members];
        }

        return $entries;
    }

    /**
     * Anfang bis zum ersten Trennzeichen; ohne Trennzeichen (oder mit einem am Anfang) der ganze Name.
     */
    private static function prefix(string $name): string
    {
        $position = strpos($name, self::SEPARATOR);

        return $position === false || $position === 0 ? $name : substr($name, 0, $position);
    }
}
