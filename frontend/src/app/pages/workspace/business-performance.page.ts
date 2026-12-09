import { Component, DestroyRef, OnInit, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { finalize } from 'rxjs';
import { ApiService } from '../../services/api.service';

const metrics = {
  CALL_CLICKS: 'Calls',
  BUSINESS_BOOKINGS: 'Bookings',
  BUSINESS_DIRECTION_REQUESTS: 'Directions',
  WEBSITE_CLICKS: 'Website clicks',
  BUSINESS_IMPRESSIONS_DESKTOP_MAPS: 'Maps views on desktop',
  BUSINESS_IMPRESSIONS_MOBILE_MAPS: 'Maps views on mobile',
  BUSINESS_IMPRESSIONS_DESKTOP_SEARCH: 'Search views on desktop',
  BUSINESS_IMPRESSIONS_MOBILE_SEARCH: 'Search views on mobile',
  MESSAGING_CLICKS: 'Messaging clicks',
  BUSINESS_FOOD_MENU_CLICKS: 'Menu clicks',
};
type Metric = keyof typeof metrics;
const overviewMetrics: Metric[] = ['CALL_CLICKS', 'BUSINESS_BOOKINGS', 'BUSINESS_DIRECTION_REQUESTS', 'WEBSITE_CLICKS'];
interface KeywordPage {
  searchKeywordsCounts?: { searchKeyword: string; insightsValue: { value?: string; threshold?: string } }[];
  nextPageToken?: string;
}
interface PerformanceData {
  multiDailyMetricTimeSeries?: { dailyMetricTimeSeries?: {
    dailyMetric: Metric;
    timeSeries?: { datedValues?: { date: { year: number; month: number; day: number }; value?: string }[] };
  }[] }[];
}

function localDate(daysAgo: number) {
  const date = new Date();
  date.setDate(date.getDate() - daysAgo);
  return [date.getFullYear(), date.getMonth() + 1, date.getDate()].map(value => String(value).padStart(2, '0')).join('-');
}

@Component({
  imports: [FormsModule, RouterLink],
  templateUrl: './business-performance.page.html',
  styleUrl: './business-performance.page.scss',
})
export class BusinessPerformancePage implements OnInit {
  private readonly api = inject(ApiService);
  private readonly destroy = inject(DestroyRef);
  readonly businessId = Number(inject(ActivatedRoute).snapshot.paramMap.get('businessId'));
  readonly metricNames = metrics;
  readonly overviewMetrics = overviewMetrics;
  readonly metricKeys = Object.keys(metrics) as Metric[];
  readonly loading = signal(false);
  readonly error = signal('');
  readonly data = signal<PerformanceData | null>(null);
  readonly locationName = signal('');
  readonly keywords = signal<KeywordPage | null>(null);
  readonly keywordLoading = signal(false);
  readonly keywordError = signal('');
  private appliedRange = { start: '', end: '' };
  readonly selected = signal<Metric | 'overview'>('overview');
  readonly grouping = signal<'day' | 'month'>('day');
  start = localDate(30);
  end = localDate(1);
  readonly today = localDate(0);

  // Index Google’s reported values by calendar date without filling unreported days.
  readonly daily = computed(() => {
    const dates = new Map<string, Partial<Record<Metric, number>>>();
    for (const group of this.data()?.multiDailyMetricTimeSeries ?? []) {
      for (const series of group.dailyMetricTimeSeries ?? []) {
        for (const point of series.timeSeries?.datedValues ?? []) {
          const { year, month, day } = point.date;
          const key = [year, month, day].map(value => String(value).padStart(2, '0')).join('-');
          const values = dates.get(key) ?? {};
          values[series.dailyMetric] = Number(point.value ?? 0);
          dates.set(key, values);
        }
      }
    }
    return dates;
  });

  readonly selectedLabel = computed(() => {
    const metric = this.selected();
    return metric === 'overview' ? 'Calls, bookings, directions and website clicks' : metrics[metric];
  });

  // Build chart buckets from the same live response for either daily detail or monthly totals.
  readonly points = computed(() => {
    const selected = this.selected();
    const buckets = new Map<string, number>();
    for (const [date, values] of this.daily()) {
      const reported = overviewMetrics.map(metric => values[metric]).filter(value => value !== undefined);
      const value = selected === 'overview'
        ? reported.length ? reported.reduce((sum, count) => sum + count, 0) : undefined
        : values[selected];
      if (value === undefined) continue;
      const key = this.grouping() === 'month' ? date.slice(0, 7) : date;
      buckets.set(key, (buckets.get(key) ?? 0) + value);
    }
    return Array.from(buckets, ([date, value]) => ({ date, value })).sort((a, b) => a.date.localeCompare(b.date));
  });
  readonly metricTotals = computed(() => {
    const totals: Partial<Record<Metric, number>> = {};
    for (const values of this.daily().values()) {
      for (const metric of this.metricKeys) {
        const value = values[metric];
        if (value !== undefined) totals[metric] = (totals[metric] ?? 0) + value;
      }
    }
    return totals;
  });
  readonly peak = computed(() => Math.max(1, ...this.points().map(point => point.value)));
  readonly total = computed(() => this.points().reduce((sum, point) => sum + point.value, 0));
  readonly latestDay = computed(() => [...this.daily().keys()].sort().at(-1));
  readonly latestValues = computed(() => this.daily().get(this.latestDay() ?? '') ?? {});

  ngOnInit() {
    this.api.getBusinessDetail(this.businessId).pipe(takeUntilDestroyed(this.destroy)).subscribe({
      next: ({ data }) => this.locationName.set(data.business.location_name),
      error: () => {},
    });
    this.load();
  }

  load() {
    if (this.loading() || this.keywordLoading()) return;
    this.keywords.set(null);
    this.keywordError.set('');
    this.appliedRange = { start: this.start, end: this.end };
    this.error.set('');
    this.data.set(null);
    this.loading.set(true);
    const query = new URLSearchParams({ start: this.start, end: this.end });
    this.api.get<PerformanceData>(`/businesses/${this.businessId}/performance?${query}`).pipe(
      takeUntilDestroyed(this.destroy), finalize(() => this.loading.set(false)),
    ).subscribe({
      next: ({ data }) => this.data.set(data),
      error: (error: Error) => this.error.set(error.message),
    });
  }

  // Keyword pagination uses the last applied dates even while the filter form is being edited.
  loadKeywords(pageToken = '') {
    if (this.loading() || this.keywordLoading()) return;
    this.keywordError.set('');
    this.keywordLoading.set(true);
    const query = new URLSearchParams({ ...this.appliedRange, view: 'keywords', page_token: pageToken });
    this.api.get<KeywordPage>(`/businesses/${this.businessId}/performance?${query}`).pipe(
      takeUntilDestroyed(this.destroy), finalize(() => this.keywordLoading.set(false)),
    ).subscribe({
      next: ({ data }) => this.keywords.set(data),
      error: (error: Error) => this.keywordError.set(error.message),
    });
  }

  drillDown(month: string) {
    if (this.keywordLoading()) return;
    const [year, number] = month.split('-').map(Number);
    this.start = month + '-01';
    const lastDay = month + '-' + String(new Date(year, number, 0).getDate()).padStart(2, '0');
    this.end = lastDay < this.today ? lastDay : this.today;
    this.grouping.set('day');
    this.load();
  }
}
