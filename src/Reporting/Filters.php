<?php

declare(strict_types=1);

namespace BusinessReporting\Reporting;

use BusinessReporting\ReportingValues;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;

require_once dirname(__DIR__) . '/ReportingValues.php';

final readonly class Filters
{
    public const ORDERS = [
        'newest' => 'Newest first',
        'oldest' => 'Oldest first',
        'highest' => 'Highest amount',
        'lowest' => 'Lowest amount',
    ];

    private function __construct(
        public string $from,
        public string $to,
        public string $department,
        public string $month,
        public string $reference,
        public string $sort,
        public int $page,
    ) {}

    public static function read(array $input, array $departments, bool $ledger): self
    {
        $from = self::text($input, 'from');
        $to = self::text($input, 'to');
        foreach ([$from, $to] as $date) {
            if ($date !== '' && !ReportingValues::validDate($date)) {
                throw new InvalidArgumentException('Enter valid dates from 2000 through 2099.');
            }
        }
        if ($from !== '' && $to !== '' && $from > $to) {
            throw new InvalidArgumentException('The start date must be on or before the end date.');
        }

        $department = self::text($input, 'department');
        if ($department !== '' && !isset($departments[$department])) {
            throw new InvalidArgumentException('Choose a known department.');
        }
        $month = $ledger ? self::text($input, 'month') : '';
        if ($month !== '' && !ReportingValues::validDate($month . '-01')) {
            throw new InvalidArgumentException('Choose a valid report month.');
        }

        $page = self::text($input, 'p', '1');
        if (preg_match('/\A[1-9][0-9]{0,3}\z/', $page) !== 1 || (int) $page > 4000) {
            throw new InvalidArgumentException('Choose a valid page.');
        }

        [$reference, $sort] = $ledger ? self::ledgerOptions($input) : ['', 'newest'];
        return new self($from, $to, $department, $month, $reference, $sort, (int) $page);
    }

    private static function ledgerOptions(array $input): array
    {
        $reference = strtoupper(trim(self::text($input, 'reference')));
        if ($reference !== '' && preg_match('/\A[A-Z0-9][A-Z0-9._-]{0,39}\z/', $reference) !== 1) {
            throw new InvalidArgumentException('Enter a reference prefix using letters, digits, periods, underscores, or hyphens.');
        }
        $sort = self::text($input, 'sort', 'newest');
        if (!isset(self::ORDERS[$sort])) {
            throw new InvalidArgumentException('Choose a valid entry order.');
        }

        return [$reference, $sort];
    }

    public static function departments(PDO $database): array
    {
        return $database->query('SELECT code, name FROM departments ORDER BY code')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** @return array{string, list<string>} */
    public function predicate(): array
    {
        $clauses = [];
        $parameters = [];
        if ($this->from !== '') {
            $clauses[] = 'e.posted_date >= ?';
            $parameters[] = $this->from;
        }
        if ($this->to !== '') {
            $clauses[] = 'e.posted_date <= ?';
            $parameters[] = $this->to;
        }
        if ($this->department !== '') {
            $clauses[] = 'e.department_id = (SELECT id FROM departments WHERE code = ?)';
            $parameters[] = $this->department;
        }
        if ($this->month !== '') {
            $start = $this->month . '-01';
            $clauses[] = 'e.posted_date BETWEEN ? AND ?';
            array_push($parameters, $start, (new DateTimeImmutable($start))->format('Y-m-t'));
        }
        if ($this->reference !== '') {
            // The validated reference alphabet contains no GLOB wildcards.
            $clauses[] = 'e.reference GLOB ?';
            $parameters[] = $this->reference . '*';
        }

        return [$clauses === [] ? '' : ' AND ' . implode(' AND ', $clauses), $parameters];
    }

    public function query(): array
    {
        return array_filter(
            [
                'from' => $this->from, 'to' => $this->to, 'department' => $this->department, 'month' => $this->month,
                'reference' => $this->reference, 'sort' => $this->sort === 'newest' ? '' : $this->sort,
            ],
            static fn (string $value): bool => $value !== '',
        );
    }

    private static function text(array $input, string $key, string $default = ''): string
    {
        $value = $input[$key] ?? $default;
        if (!is_string($value) || strlen($value) > 40) {
            throw new InvalidArgumentException('One of the supplied filters is invalid.');
        }
        return $value;
    }

}
