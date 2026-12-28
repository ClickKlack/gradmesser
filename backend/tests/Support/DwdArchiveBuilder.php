<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Support;

use RuntimeException;
use ZipArchive;

/**
 * Baut kleine ZIP-Archive im Format des DWD mit erfundener Station 00042
 * „Musterstadt-Süd“: Zeilen mit Leerzeichen, Semikolon, „eor“ und CRLF,
 * Metadaten in Latin-1 wie im Original.
 */
final class DwdArchiveBuilder
{
    /**
     * @param list<string> $rows Zeilen ohne Stations-ID, etwa „19790105;   10;  -3.7;  -8.0“
     */
    public static function daily(string $file, array $rows, bool $withName = true): string
    {
        $product = ['STATIONS_ID;MESS_DATUM;QN_4; TXK; TNK;eor'];
        foreach ($rows as $row) {
            $product[] = '         42;' . $row . ';eor';
        }
        $files = ['produkt_klima_tag_19790101_20261227_00042.txt' => implode("\r\n", $product) . "\r\n"];
        if ($withName) {
            $files['Metadaten_Stationsname_Betreibername_00042.txt'] = self::names();
        }

        return self::write($file, $files);
    }

    /**
     * @param list<string> $rows Zeilen ohne Stations-ID, etwa „1979010517;    5;  -3.7“
     * @param list<string> $references Zeilen wie „19790101;19911101;Stundenwerte in MEZ (MD)“
     */
    public static function hourly(string $file, array $rows, array $references): string
    {
        $product = ['STATIONS_ID;MESS_DATUM;QN_9;TT_TU;eor'];
        foreach ($rows as $row) {
            $product[] = '         42;' . $row . ';eor';
        }
        $parameters = ['Stations_ID;Von_Datum;Bis_Datum;Stationsname;Parameter;Parameterbeschreibung;Einheit;'
            . 'Datenquelle (Strukturversion=SV);Zusatz-Info;Besonderheiten;Literaturhinweis;eor;'];
        foreach ($references as $reference) {
            [$from, $to, $note] = explode(';', $reference);
            $parameters[] = "42;{$from};{$to};Musterstadt-Süd;TT_TU;Lufttemperatur;°C;Quelle;{$note};;;eor;";
            $parameters[] = "42;{$from};{$to};Musterstadt-Süd;RF_TU;relative Feuchte;%;Quelle;MESZ;;;eor;";
        }
        $parameters[] = 'Legende: FT  = Folgetag; GZ = Gesetzliche Zeit';

        return self::write($file, [
            'produkt_tu_stunde_19790101_20261227_00042.txt' => implode("\r\n", $product) . "\r\n",
            'Metadaten_Parameter_tu_stunde_00042.txt' => self::latin1(implode("\r\n", $parameters) . "\r\n"),
            'Metadaten_Stationsname_Betreibername_00042.txt' => self::names(),
        ]);
    }

    /**
     * @param array<string, string> $files
     */
    public static function write(string $file, array $files): string
    {
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('ZIP ließ sich nicht anlegen: ' . $file);
        }
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $file;
    }

    private static function names(): string
    {
        return self::latin1(implode("\r\n", [
            'Stations_ID;Stationsname;Von_Datum;Bis_Datum',
            '  42;Musterdorf;19500101;19781231',
            '  42;Musterstadt-Süd;19790101;',
            '',
            'Stations_ID;Betreibername;Von_Datum;Bis_Datum',
            '  42;Wetterdienst;19500101;19901231',
            '  42;DWD;19910101;',
            'generiert: 28.12.2026 --  Deutscher Wetterdienst  --',
        ]) . "\r\n");
    }

    private static function latin1(string $text): string
    {
        return mb_convert_encoding($text, 'ISO-8859-1', 'UTF-8');
    }
}
