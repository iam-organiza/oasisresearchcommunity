<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Http\Response;

/**
 * One calendar entry as an .ics download ("Add to calendar"): an event's
 * times, or an all-day reminder such as an opportunity's closing date.
 * Text is escaped and long lines folded as the format asks.
 */
final class CalendarFile
{
    /**
     * @param  array{uid: string, summary: string, description: string, url: string, location?: string|null, starts?: CarbonInterface, ends?: CarbonInterface, day?: CarbonInterface}  $entry
     */
    public static function download(array $entry, string $filename): Response
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//OASIS Research Community//Site//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:'.$entry['uid'].'@'.parse_url((string) config('app.url'), PHP_URL_HOST),
            'DTSTAMP:'.self::utc(now()),
        ];
        if (isset($entry['day'])) {
            // All day: the date itself, ending the next day.
            $lines[] = 'DTSTART;VALUE=DATE:'.$entry['day']->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:'.$entry['day']->copy()->addDay()->format('Ymd');
        } else {
            $lines[] = 'DTSTART:'.self::utc($entry['starts'] ?? now());
            $lines[] = 'DTEND:'.self::utc($entry['ends'] ?? now());
        }
        $lines[] = 'SUMMARY:'.self::text($entry['summary']);
        $lines[] = 'DESCRIPTION:'.self::text($entry['description']);
        if (! empty($entry['location'])) {
            $lines[] = 'LOCATION:'.self::text($entry['location']);
        }
        $lines[] = 'URL:'.$entry['url'];
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        $body = collect($lines)->map(fn (string $line) => self::fold($line))->join("\r\n")."\r\n";

        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.ics"',
        ]);
    }

    private static function utc(CarbonInterface $at): string
    {
        return $at->copy()->utc()->format('Ymd\THis\Z');
    }

    private static function text(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\\,', '\\n', '\\n'], $value);
    }

    /** Lines over 75 octets are folded, without splitting a character. */
    private static function fold(string $line): string
    {
        $parts = [];
        while (strlen($line) > 74) {
            $part = mb_strcut($line, 0, 74, 'UTF-8');
            $parts[] = $part;
            $line = substr($line, strlen($part));
        }
        $parts[] = $line;

        return implode("\r\n ", $parts);
    }
}
