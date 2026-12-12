<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\Translator;

/**
 * Day and month names for dates (translatedFormat, diffForHumans) in each language of the site.
 * Carbon has Filipino but no Bisaya, so Bisaya is added here; both keep AM/PM, which is what
 * people in Tagum write and read (Carbon's Filipino would say N.U./N.H.).
 */
class DateLanguage
{
    public static function register(): void
    {
        $translator = Carbon::getTranslator();

        if (! $translator instanceof Translator) {
            return;
        }

        $translator->setMessages('fil', ['meridiem' => ['AM', 'PM']]);
        $translator->setMessages('ceb', self::bisaya());
    }

    /**
     * @return array<string, mixed>
     */
    private static function bisaya(): array
    {
        return [
            'months' => ['Enero', 'Pebrero', 'Marso', 'Abril', 'Mayo', 'Hunyo', 'Hulyo', 'Agosto', 'Septiyembre', 'Oktubre', 'Nobyembre', 'Disyembre'],
            'months_short' => ['Ene', 'Peb', 'Mar', 'Abr', 'May', 'Hun', 'Hul', 'Ago', 'Sep', 'Okt', 'Nob', 'Dis'],
            'weekdays' => ['Domingo', 'Lunes', 'Martes', 'Miyerkoles', 'Huwebes', 'Biyernes', 'Sabado'],
            'weekdays_short' => ['Dom', 'Lun', 'Mar', 'Miy', 'Huw', 'Biy', 'Sab'],
            'weekdays_min' => ['Do', 'Lu', 'Ma', 'Mi', 'Hu', 'Bi', 'Sa'],
            'meridiem' => ['AM', 'PM'],
            'year' => ':count ka tuig',
            'y' => ':count ka tuig',
            'a_year' => 'usa ka tuig',
            'month' => ':count ka bulan',
            'm' => ':count ka bulan',
            'a_month' => 'usa ka bulan',
            'week' => ':count ka semana',
            'w' => ':count ka semana',
            'a_week' => 'usa ka semana',
            'day' => ':count ka adlaw',
            'd' => ':count ka adlaw',
            'a_day' => 'usa ka adlaw',
            'hour' => ':count ka oras',
            'h' => ':count ka oras',
            'a_hour' => 'usa ka oras',
            'minute' => ':count ka minuto',
            'min' => ':count ka minuto',
            'a_minute' => 'usa ka minuto',
            'second' => ':count ka segundo',
            's' => ':count ka segundo',
            'a_second' => 'pipila ka segundo',
            'ago' => ':time ang milabay',
            'from_now' => 'sulod sa :time',
            'after' => ':time human',
            'before' => ':time una',
            'diff_now' => 'karon lang',
            'diff_today' => 'karong adlawa',
            'diff_yesterday' => 'gahapon',
            'diff_tomorrow' => 'ugma',
        ];
    }
}
