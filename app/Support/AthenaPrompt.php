<?php

namespace App\Support;

use UnexpectedValueException;

final class AthenaPrompt
{
    // Only public reporting vocabulary crosses the provider boundary.
    private const VOCABULARY = '
        a about above across active actual after all also am an and annual animal animals answer any
        are as at available average ai before between birth births birthdate bolus both breakdown breed
        breedable breeding bull bulls by calf calves calving can carabao carabaos cbed check classification
        collection compare confirmed cooperative cooperatives count counts cow cows current currently
        daily dashboard data date dates days dead december details diagnosis directory do does dry during
        earliest each email entries entry estrus event events exit exits export female first for from
        general grouped grouping had has have health herd history how if import imports in inventory is it
        january february march april may june july august september october november december
        last lactating lactation latest least list liters litres live local logged login
        male manure many match max maximum meat milk min minimum month monthly months monitoring more most
        mtd much my name named natural negative new next nm no not number of off on only or other out
        overdue per period please pm positive pregnancy pregnant previous private products production
        quarter quarterly record recorded records registration registry relative report reports reproduction
        same semen service services show since source status summary summarize technician technicians test
        testing than that the their then this through to today total totals traded treatment us vaccination
        value water buffalo week weekly weeks were what when where which who window with workbook year yearly
        years yesterday farmer farmers fhpr bcs pd et ftai nh es deworming
        ang ano anong apat asan at buhay bakit baka bago bilang buntis buwan dati dito doon gatas guya
        hanggang habang ilan ilang ilista ipakita ito kada kailan kalabaw kanila kasama katay kasalukuyan
        kaya lahat litro magbigay magkano mga mula ngayon naman namin nang nanganak nating naitala
        nito noong nila ng nagpapagatas nakaraan na na-out namatay nakalipas panganganak paki
        paano pa para pareho parehong po pukol saan sa sabi sila sino taon tungkol ulit wala unang
    ';

    private array $values = [];

    private array $aliases = [];

    private array $words;

    public function __construct()
    {
        $this->words = array_fill_keys(preg_split('/\s+/', trim(self::VOCABULARY)), true);
    }

    public function messages(array $questions, array $previous): array
    {
        $messages = array_map(fn ($question) => [
            'role' => 'user',
            'content' => $this->mask($question['content']),
        ], $questions);
        $guide = "Route the last question. Today is ".now('Asia/Manila')->toDateString()." in Asia/Manila.\n"
            .(new AthenaData)->guide()."\n"
            .'VALUE1, YEAR1, DATE1 and DAY1 (and subsequent numbers) are opaque local values. '
            .'Copy the whole token to the appropriate filter; do not guess its contents. '
            .'For month or day bounds use YYYY-MM-DD, substituting YEAR1 or DAY1 where supplied. Never include tokens in a general answer.';
        if ($previous !== []) {
            $guide .= "\nPrior reporting filters for follow-ups: ".json_encode(array_map(function ($query) {
                foreach ($query['filters'] as $key => $value) {
                    $query['filters'][$key] = is_bool($value) ? $value :
                        (in_array($key, ['metric', 'group_by', 'method', 'diagnosis', 'status', 'sex', 'reproductive_status', 'period', 'estrus', 'collection_period', 'product_type', 'birth_outcome'], true)
                            && isset($this->words[mb_strtolower((string) $value)]) ? $value : $this->alias((string) $value));
                }

                return ['module' => $query['module'], 'filters' => $query['filters']];
            }, $previous), JSON_THROW_ON_ERROR);
        }

        return [['role' => 'system', 'content' => $guide], ...$messages];
    }

    public function restore(array $queries): array
    {
        foreach ($queries as &$query) {
            if (!is_array($query) || !is_array($query['filters'] ?? null)) {
                continue;
            }
            foreach ($query['filters'] as $key => &$value) {
                if (!is_string($value)) {
                    continue;
                }
                $token = strtoupper($value);
                if (isset($this->values[$token])) {
                    $value = $this->values[$token];
                } elseif (in_array($key, ['date_from', 'date_to'], true)
                    && preg_match('/^(YEAR[0-9]+|\d{4})-(\d{2})-(DAY[0-9]+|\d{2})$/D', $token, $parts)) {
                    $year = $this->values[$parts[1]] ?? $parts[1];
                    $day = $this->values[$parts[3]] ?? $parts[3];
                    if (!ctype_digit($year) || !ctype_digit($day)) {
                        throw new UnexpectedValueException('Unknown local date component.');
                    }
                    $value = sprintf('%04d-%s-%02d', (int) $year, $parts[2], (int) $day);
                } elseif (in_array($key, ['farmer', 'cooperative', 'animal_id', 'technician'], true)
                    || preg_match('/\b(?:VALUE|YEAR|DATE|DAY)[0-9]+\b/i', $value)) {
                    throw new UnexpectedValueException('Unknown local reporting value.');
                }
            }
            unset($value);
        }
        unset($query);

        return $queries;
    }

    private function mask(string $question): string
    {
        if (preg_match('~(?:postgres(?:ql)?|mysql)://|-----BEGIN [A-Z ]*PRIVATE KEY-----|\bgsk_[\w-]+|\b(?:authorization|password|passwd|(?:[a-z]+[ _-])?api[ _-]?key|app_key|secret|access[ _-]?token|db_[a-z_]+)\s*[:=]|\bBearer\s+\S+~i', $question)) {
            throw new UnexpectedValueException('Credential material is not a reporting filter.');
        }
        preg_match_all('~"[^"\r\n]+"|[“][^”\r\n]+[”]|[\p{L}\p{N}]+(?:[-_./@][\p{L}\p{N}]+)*~u', $question, $matches, PREG_OFFSET_CAPTURE);
        $tokens = [];
        $start = $end = null;
        $flush = function () use (&$start, &$end, &$tokens, $question): void {
            if ($start !== null) {
                $tokens[] = $this->alias(substr($question, $start, $end - $start));
                $start = $end = null;
            }
        };
        $previousWord = '';
        foreach ($matches[0] as [$text, $offset]) {
            $lower = mb_strtolower($text);
            $capitalized = preg_match('/^\p{Lu}/u', $text) === 1;
            $scopedName = $capitalized && in_array($previousWord, ['farmer', 'cooperative', 'technician', 'named', 'kay', 'ni'], true);
            if ($text[0] === '"' || str_starts_with($text, '“')) {
                $flush();
                $tokens[] = $this->alias(mb_substr($text, 1, -1));
            } elseif (preg_match('/^(?:\d{1,2}|\d{4}|\d{4}-\d{2}-\d{2})$/D', $text)) {
                $flush();
                $tokens[] = $this->alias($text);
            } elseif (isset($this->words[$lower]) && !$scopedName && ($start === null || !$capitalized)) {
                $flush();
                $tokens[] = $lower;
            } else {
                $start ??= $offset;
                $end = $offset + strlen($text);
            }
            $previousWord = $lower;
        }
        $flush();

        return implode(' ', $tokens);
    }

    private function alias(string $value): string
    {
        if (isset($this->aliases[$value])) {
            return $this->aliases[$value];
        }
        $kind = match (true) {
            preg_match('/^\d{4}$/D', $value) === 1 => 'YEAR',
            preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) === 1 => 'DATE',
            preg_match('/^(?:0?[1-9]|[12]\d|3[01])$/D', $value) === 1 => 'DAY',
            default => 'VALUE',
        };
        $token = $kind.(count($this->values) + 1);
        $this->values[$token] = $value;

        return $this->aliases[$value] = $token;
    }
}
