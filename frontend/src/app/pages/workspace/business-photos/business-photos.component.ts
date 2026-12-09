// Shows Google gallery photos for the selected business location.
import { Component, DestroyRef, ElementRef, OnInit, inject, input, signal, viewChild } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Location } from '@angular/common';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { finalize } from 'rxjs';
import { ApiService } from '../../../services/api.service';
import { WorkspaceDatePipe } from '../../../pipes/workspace-date.pipe';

import { Photo, PhotoSource, photoCategories } from './business-photo';

@Component({
  selector: 'app-business-photos',
  imports: [RouterLink, WorkspaceDatePipe],
  templateUrl: './business-photos.component.html',
  styleUrl: './business-photos.component.scss',
})
export class BusinessPhotosComponent implements OnInit {
  readonly businessId = input.required<number>();
  readonly locationName = input.required<string>();
  private readonly api = inject(ApiService);
  private readonly destroy = inject(DestroyRef);
  private readonly dialog = viewChild.required<ElementRef<HTMLDialogElement>>('viewer');
  private readonly route = inject(ActivatedRoute);
  private readonly location = inject(Location);
  readonly source = signal<PhotoSource>(this.route.snapshot.queryParamMap.get('photoSource') === 'customers' ? 'customers' : 'business');
  readonly photos = signal<Photo[]>([]);
  readonly nextPage = signal<string | null>(null);
  readonly loading = signal(false);
  readonly galleryError = signal('');
  readonly notice = (this.location.getState() as { photoNotice?: string } | null)?.photoNotice ?? '';
  readonly unavailable = signal<ReadonlySet<string>>(new Set());
  readonly viewed = signal<Photo | null>(null);
  readonly categories = photoCategories;

  ngOnInit() {
    this.load();
  }

  get endpoint() { return '/businesses/' + this.businessId() + '/photos'; }

  setSource(source: PhotoSource) {
    if (this.source() === source || this.loading()) return;
    this.source.set(source);
    this.photos.set([]);
    this.nextPage.set(null);
    this.load();
  }

  load(older = false) {
    if (this.loading()) return;
    const token = older ? this.nextPage() : null;
    this.loading.set(true);
    this.galleryError.set('');
    const query = new URLSearchParams({ source: this.source() });
    if (token) query.set('page_token', token);
    this.api.get<{ photos: Photo[]; next_page_token: string | null }>(this.endpoint + '?' + query).pipe(
      takeUntilDestroyed(this.destroy),
      finalize(() => this.loading.set(false)),
    ).subscribe({
      next: ({ data }) => {
        if (!older) this.unavailable.set(new Set());
        const known = new Map((older ? this.photos() : []).map(photo => [photo.id, photo]));
        for (const photo of data.photos) known.set(photo.id, photo);
        this.photos.set([...known.values()]);
        this.nextPage.set(data.next_page_token === token ? null : data.next_page_token);
      },
      error: (error: Error) => this.galleryError.set(error.message),
    });
  }

  openPhoto(photo: Photo) {
    if (!photo.url && !photo.thumbnail_url) return;
    this.viewed.set(photo);
    this.dialog().nativeElement.showModal();
  }

  closePhoto() {
    this.dialog().nativeElement.close();
  }

  markUnavailable(id: string) {
    this.unavailable.update(values => new Set([...values, id]));
  }
}
