// Builds editable tabs from Google profile data and preserves unsaved values when another section is saved.
import { NgTemplateOutlet } from '@angular/common';
import { Component, DestroyRef, OnInit, inject, input, output, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { Observable } from 'rxjs';
import { ApiResponse, ApiService } from '../../../services/api.service';

interface Period { openDay: string; closeDay: string; openTime: string; closeTime: string }
interface SpecialPeriod { startDate: string; endDate: string; closed: boolean; openTime: string; closeTime: string }
interface Hours { hoursTypeId: string; periods: Period[] }
interface Category { name: string; displayName: string; moreHoursTypes?: { hoursTypeId: string; localizedDisplayName?: string; displayName?: string }[] }
interface Address { regionCode: string; administrativeArea: string; locality: string; sublocality: string; postalCode: string; addressLines: string[] }
interface Area { businessType: string; regionCode?: string; places: { placeInfos: { placeName: string; placeId: string }[] } }
interface GoogleDate { year: number; month: number; day?: number }
type GoogleTime = string | { hours?: number; minutes?: number };
type GooglePeriod = Omit<Period, 'openTime' | 'closeTime'> & { openTime: GoogleTime; closeTime: GoogleTime };
interface GoogleProfile {
  title: string; websiteUri?: string; profile?: { description?: string };
  openInfo?: { openingDate?: GoogleDate; status?: string; canReopen?: boolean };
  categories?: { primaryCategory?: Category; additionalCategories?: Category[] };
  phoneNumbers?: { primaryPhone?: string; additionalPhones?: string[] };
  storefrontAddress?: Address; serviceArea?: Area;
  latlng?: { latitude: number; longitude: number }; metadata?: { hasPendingEdits?: boolean; mapsUri?: string };
  regularHours?: { periods: GooglePeriod[] };
  specialHours?: { specialHourPeriods: { startDate: GoogleDate; endDate?: GoogleDate; closed?: boolean; openTime?: GoogleTime; closeTime?: GoogleTime }[] };
  moreHours?: { hoursTypeId: string; periods: GooglePeriod[] }[];
}
type AttributeValue = string | boolean | number | unknown[] | { setValues?: string[]; unsetValues?: string[] } | null;
interface Attribute {
  id: string; label: string; group: string; type: 'BOOL' | 'ENUM' | 'REPEATED_ENUM' | 'URI';
  repeatable: boolean; options: { value: string; displayName: string }[]; value: AttributeValue;
}
interface ProfileDraft {
  title: string; description: string; openingDate: string; status: string; websiteUri: string;
  categories: { primaryCategory: string; additionalCategories: string[] };
  phoneNumbers: { primaryPhone: string; additionalPhones: string[] };
  storefrontAddress: Address | null; serviceArea: Area | null;
  latlng: { latitude: number | null; longitude: number | null } | null;
  regularHours: Period[]; specialHours: SpecialPeriod[]; moreHours: Hours[];
}

@Component({
  selector: 'app-profile-editor',
  imports: [FormsModule, NgTemplateOutlet],
  templateUrl: './profile-editor.component.html',
})
export class ProfileEditorComponent implements OnInit {
  private readonly api = inject(ApiService);
  private readonly destroy = inject(DestroyRef);
  readonly businessId = input.required<number>();
  readonly initialTab = input<string | null>(null);
  readonly closed = output<void>();
  readonly saved = output<void>();
  readonly busy = signal(false);
  readonly error = signal('');
  readonly notice = signal('');
  readonly tabs = ['About', 'Contact', 'Location', 'Hours', 'More'] as const;
  readonly days = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY', 'SUNDAY'];
  readonly emptyAddress: Address = { regionCode: '', administrativeArea: '', locality: '', sublocality: '', postalCode: '', addressLines: [''] };
  activeTab: typeof this.tabs[number] = 'About';
  draft?: ProfileDraft;
  private original?: ProfileDraft;
  live?: GoogleProfile;
  mapPinEditable = false;
  country = '';
  categorySearch = '';
  categoryResults: Category[] = [];
  categoryLabels = new Map<string, string>();
  attributeRows: Attribute[] | null = null;
  attributeDraft: Record<string, AttributeValue> = {};
  private readonly fieldsByTab = {
    About: ['title', 'description', 'openingDate', 'categories'],
    Contact: ['phoneNumbers', 'websiteUri'],
    Location: ['storefrontAddress', 'serviceArea', 'latlng'],
    Hours: ['status', 'regularHours', 'specialHours', 'moreHours'],
    More: [],
  } as const;

  ngOnInit() {
    this.activeTab = this.tabs.find(tab => tab === this.initialTab()) ?? 'About';
    this.reload();
  }

  private endpoint(suffix = 'profile-editor') {
    return '/businesses/' + this.businessId() + '/' + suffix;
  }

  reload() {
    this.run(this.api.get<{ location: GoogleProfile; mapPinEditable: boolean }>(this.endpoint()), result => {
      this.mapPinEditable = result.mapPinEditable;
      this.setProfile(result.location);
      this.setTab(this.activeTab);
    });
  }

  private setProfile(profile: GoogleProfile) {
    this.live = profile;
    this.country = profile.storefrontAddress?.regionCode ?? profile.serviceArea?.regionCode ?? this.country;
    const primary = profile.categories?.primaryCategory;
    const additional = profile.categories?.additionalCategories ?? [];
    for (const category of [...(primary ? [primary] : []), ...additional]) {
      this.categoryLabels.set(category.name, category.displayName || category.name);
    }
    const draft: ProfileDraft = {
      title: profile.title, description: profile.profile?.description ?? '',
      openingDate: this.date(profile.openInfo?.openingDate), status: profile.openInfo?.status ?? 'OPEN',
      websiteUri: profile.websiteUri ?? '',
      categories: { primaryCategory: primary?.name ?? '', additionalCategories: additional.map(c => c.name) },
      phoneNumbers: { primaryPhone: profile.phoneNumbers?.primaryPhone ?? '', additionalPhones: profile.phoneNumbers?.additionalPhones ?? [] },
      storefrontAddress: profile.storefrontAddress ? { ...this.emptyAddress, ...profile.storefrontAddress } : null,
      serviceArea: profile.serviceArea ? { ...profile.serviceArea, places: { placeInfos: profile.serviceArea.places?.placeInfos ?? [] } } : null,
      latlng: profile.latlng ?? null,
      regularHours: (profile.regularHours?.periods ?? []).map(row => this.period(row)),
      specialHours: (profile.specialHours?.specialHourPeriods ?? []).map(row => ({
        startDate: this.date(row.startDate), endDate: this.date(row.endDate), closed: row.closed ?? false,
        openTime: this.time(row.openTime), closeTime: this.time(row.closeTime),
      })),
      moreHours: (profile.moreHours ?? []).map(row => ({ hoursTypeId: row.hoursTypeId, periods: (row.periods ?? []).map(period => this.period(period)) })),
    };
    this.draft = draft;
    this.original = structuredClone(draft);
  }

  setTab(tab: typeof this.tabs[number]) {
    this.activeTab = tab;
    if ((tab === 'Contact' || tab === 'More') && !this.attributeRows && !this.busy()) this.loadAttributes();
  }

  loadAttributes() {
    this.run(this.api.get<Attribute[]>(this.endpoint('profile-attributes')), rows => this.setAttributes(rows));
  }

  private setAttributes(rows: Attribute[]) {
    this.attributeRows = rows;
    this.attributeDraft = Object.fromEntries(rows.map(row => [row.id, structuredClone(row.value)]));
  }

  get visibleAttributes() {
    return (this.attributeRows ?? []).filter(row => this.isChat(row) === (this.activeTab === 'Contact'));
  }

  get attributeGroups() {
    return [...new Set(this.visibleAttributes.map(row => row.group))];
  }

  private isChat(row: Attribute) {
    return row.id === 'url_whatsapp' || row.id === 'url_text_messaging';
  }

  get moreHoursTypes() {
    const categories = this.live?.categories;
    const types = [categories?.primaryCategory, ...(categories?.additionalCategories ?? [])]
      .flatMap(category => category?.moreHoursTypes ?? []);
    return [...new Map(types.map(type => [type.hoursTypeId, type])).values()];
  }

  addPeriod(periods: Period[]) {
    periods.push({ openDay: 'MONDAY', closeDay: 'MONDAY', openTime: '09:00', closeTime: '17:00' });
  }

  addSpecial(draft: ProfileDraft) {
    draft.specialHours.push({ startDate: '', endDate: '', closed: false, openTime: '09:00', closeTime: '17:00' });
  }

  addMore(draft: ProfileDraft) {
    const type = this.moreHoursTypes.find(item => !draft.moreHours.some(row => row.hoursTypeId === item.hoursTypeId));
    if (type) draft.moreHours.push({ hoursTypeId: type.hoursTypeId, periods: [] });
  }

  addAddress(draft: ProfileDraft) {
    draft.storefrontAddress = { ...structuredClone(this.emptyAddress), regionCode: this.country };
  }

  setPrimary(draft: ProfileDraft, category: string) {
    draft.categories.primaryCategory = category;
    draft.categories.additionalCategories = draft.categories.additionalCategories.filter(value => value !== category);
  }

  searchCategories() {
    const query = new URLSearchParams({ q: this.categorySearch.trim(), region: this.country.trim().toUpperCase() });
    this.run(this.api.get<Category[]>(this.endpoint('profile-categories') + '?' + query), rows => {
      this.categoryResults = rows;
      for (const category of rows) this.categoryLabels.set(category.name, category.displayName);
    });
  }

  saveFields() {
    if (!this.draft || !this.original) return;
    const draft = this.draft;
    const original = this.original;
    const changes = Object.fromEntries(this.fieldsByTab[this.activeTab]
      .filter(key => JSON.stringify(draft[key]) !== JSON.stringify(original[key]))
      .map(key => [key, key === 'openingDate' ? draft.openingDate || null : draft[key]]));
    if ((changes['serviceArea'] as Area | undefined)?.businessType === 'CUSTOMER_LOCATION_ONLY') {
      changes['storefrontAddress'] = null;
    }
    if (!Object.keys(changes).length) {
      this.notice.set('No changes to save in this section.');
      return;
    }
    this.run(this.api.put<GoogleProfile>(this.endpoint(), changes), profile => {
      // Keep unsaved edits in the other sections when Google returns the refreshed profile.
      const hiddenEdits = Object.fromEntries((Object.keys(draft) as (keyof ProfileDraft)[])
        .filter(key => !(key in changes) && JSON.stringify(draft[key]) !== JSON.stringify(original[key]))
        .map(key => [key, draft[key]]));
      this.setProfile(profile);
      if ('categories' in changes || 'storefrontAddress' in changes || 'serviceArea' in changes) {
        this.attributeRows = null;
        this.attributeDraft = {};
      }
      Object.assign(this.draft!, hiddenEdits);
      this.notice.set('Submitted to Google. Some edits may be pending review.');
      this.saved.emit();
    });
  }

  saveAttributes() {
    const changes = Object.fromEntries(this.visibleAttributes
      .filter(row => JSON.stringify(row.value) !== JSON.stringify(this.attributeDraft[row.id]))
      .map(row => [row.id, this.attributeDraft[row.id] === '' ? null : this.attributeDraft[row.id]]));
    if (!Object.keys(changes).length) {
      this.notice.set('No attribute changes to save.');
      return;
    }
    this.run(this.api.put<Attribute[]>(this.endpoint('profile-attributes'), changes), rows => {
      const edited = Object.fromEntries((this.attributeRows ?? []).filter(row => !(row.id in changes)
        && JSON.stringify(row.value) !== JSON.stringify(this.attributeDraft[row.id])).map(row => [row.id, this.attributeDraft[row.id]]));
      this.setAttributes(rows);
      Object.assign(this.attributeDraft, edited);
      this.notice.set('Attributes submitted to Google.');
    });
  }

  enumState(id: string, option: string) {
    const current = this.attributeDraft[id];
    if (!current || typeof current !== 'object' || Array.isArray(current)) return '';
    return current.setValues?.includes(option) ? 'yes' : current.unsetValues?.includes(option) ? 'no' : '';
  }

  setEnumState(id: string, option: string, state: string) {
    const current = this.attributeDraft[id];
    const values = current && typeof current === 'object' && !Array.isArray(current) ? current : {};
    const setValues = (values.setValues ?? []).filter(item => item !== option);
    const unsetValues = (values.unsetValues ?? []).filter(item => item !== option);
    if (state === 'yes') setValues.push(option);
    if (state === 'no') unsetValues.push(option);
    this.attributeDraft[id] = setValues.length || unsetValues.length ? { setValues, unsetValues } : null;
  }

  private period(row: GooglePeriod): Period {
    return { ...row, openTime: this.time(row.openTime), closeTime: this.time(row.closeTime) };
  }

  private time(value?: GoogleTime) {
    if (typeof value === 'string') return value.slice(0, 5);
    return [value?.hours ?? 0, value?.minutes ?? 0].map(part => String(part).padStart(2, '0')).join(':');
  }

  private date(value?: GoogleDate) {
    if (!value?.year || !value.month) return '';
    return [value.year, value.month, ...(value.day ? [value.day] : [])].map(part => String(part).padStart(2, '0')).join('-');
  }

  private run<T>(request: Observable<ApiResponse<T>>, success: (data: T) => void) {
    if (this.busy()) return;
    this.busy.set(true);
    this.error.set('');
    this.notice.set('');
    request.pipe(takeUntilDestroyed(this.destroy)).subscribe({
      next: result => {
        // The linked Contact and More tabs can start a second request after profile load.
        this.busy.set(false);
        success(result.data);
      },
      error: (error: Error) => {
        this.busy.set(false);
        this.error.set(error.message);
      },
    });
  }
}
