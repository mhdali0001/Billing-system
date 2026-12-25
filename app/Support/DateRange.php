<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

/**
 * فترة زمنية للفلترة (اليوم، هذا الشهر، فترة مخصصة...).
 */
final class DateRange
{
    public const PERIODS = [
        'today' => 'اليوم',
        'yesterday' => 'أمس',
        'week' => 'هذا الأسبوع',
        'month' => 'هذا الشهر',
        'last_month' => 'الشهر الماضي',
        'year' => 'هذه السنة',
        'all' => 'كل الفترات',
        'custom' => 'فترة مخصصة',
    ];

    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly string $period,
    ) {}

    public static function fromRequest(Request $request, string $default = 'month'): self
    {
        $period = $request->query('period', $default);

        if (! is_string($period) || ! array_key_exists($period, self::PERIODS)) {
            $period = $default;
        }

        return self::forPeriod($period, $request->query('from'), $request->query('to'));
    }

    public static function forPeriod(string $period, mixed $from = null, mixed $to = null): self
    {
        $today = CarbonImmutable::today();

        // الفترات تغطي الأسبوع/الشهر/السنة كاملة، حتى تدخل المصاريف والسحوبات المسجلة بتاريخ لاحق في نفس الفترة
        return match ($period) {
            'today' => new self($today, $today, $period),
            'yesterday' => new self($today->subDay(), $today->subDay(), $period),
            'week' => new self(
                $today->startOfWeek(CarbonInterface::SATURDAY),
                $today->endOfWeek(CarbonInterface::FRIDAY)->startOfDay(),
                $period,
            ),
            'last_month' => new self(
                $today->subMonthNoOverflow()->startOfMonth(),
                $today->subMonthNoOverflow()->endOfMonth()->startOfDay(),
                $period,
            ),
            'year' => new self($today->startOfYear(), $today->endOfYear()->startOfDay(), $period),
            'all' => new self(CarbonImmutable::create(2000, 1, 1), $today->endOfYear()->startOfDay(), $period),
            'custom' => self::custom($from, $to, $today),
            default => new self($today->startOfMonth(), $today->endOfMonth()->startOfDay(), 'month'),
        };
    }

    private static function custom(mixed $from, mixed $to, CarbonImmutable $today): self
    {
        $fromDate = self::parse($from) ?? $today->startOfMonth();
        $toDate = self::parse($to) ?? $today->endOfMonth()->startOfDay();

        if ($fromDate->greaterThan($toDate)) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        return new self($fromDate, $toDate, 'custom');
    }

    private static function parse(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        // يرفض التواريخ غير الموجودة مثل 2026-02-31 بدل أن يحوّلها بصمت إلى 3 آذار
        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    /**
     * حدود الفترة كنصوص تاريخ/وقت، لاستخدامها مع whereBetween على أعمدة التاريخ.
     *
     * @return array{0: string, 1: string}
     */
    public function bounds(): array
    {
        return [
            $this->from->startOfDay()->toDateTimeString(),
            $this->to->endOfDay()->toDateTimeString(),
        ];
    }

    public function label(): string
    {
        if ($this->period === 'all') {
            return self::PERIODS['all'];
        }

        // الشرطة (-) داخل نص عربي تجعل المتصفح يقلب أجزاء التاريخ؛ الشرطة المائلة لا تفعل ذلك
        if ($this->from->equalTo($this->to)) {
            return $this->from->format('Y/m/d');
        }

        return 'من '.$this->from->format('Y/m/d').' إلى '.$this->to->format('Y/m/d');
    }

    /**
     * الفترة كما تحتاجها واجهة Vue (شريط الفلترة والعناوين).
     *
     * @return array{period: string, from: string, to: string, label: string, query: array<string, string>}
     */
    public function toArray(): array
    {
        return [
            'period' => $this->period,
            'from' => $this->from->format('Y-m-d'),
            'to' => $this->to->format('Y-m-d'),
            'label' => $this->label(),
            'query' => $this->query(),
        ];
    }

    /** @return array<string, string> */
    public function query(): array
    {
        return $this->period === 'custom'
            ? ['period' => 'custom', 'from' => $this->from->format('Y-m-d'), 'to' => $this->to->format('Y-m-d')]
            : ['period' => $this->period];
    }
}
