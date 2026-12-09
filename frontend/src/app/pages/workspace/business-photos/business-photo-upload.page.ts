// Uploads one photo after confirming which business location owns the gallery.
import { Component, DestroyRef, OnInit, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { finalize } from 'rxjs';
import { ApiService, BusinessItem } from '../../../services/api.service';
import { Photo, PhotoSource, photoCategories, uploadPhotoCategories } from './business-photo';

@Component({
  imports: [FormsModule, RouterLink],
  templateUrl: './business-photo-upload.page.html',
  styleUrl: './business-photo-upload.page.scss',
})
export class BusinessPhotoUploadPage implements OnInit {
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly api = inject(ApiService);
  private readonly destroy = inject(DestroyRef);
  private readonly businessId = Number(this.route.snapshot.paramMap.get('businessId'));
  readonly returnSource: PhotoSource = this.route.snapshot.queryParamMap.get('photoSource') === 'customers'
    ? 'customers' : 'business';
  readonly business = signal<BusinessItem | null>(null);
  readonly loading = signal(false);
  readonly uploading = signal(false);
  readonly error = signal('');
  readonly uploadError = signal('');
  readonly categories = photoCategories;
  readonly uploadCategories = uploadPhotoCategories;
  selected: File | null = null;
  previewUrl: string | null = null;
  category = 'ADDITIONAL';

  ngOnInit() {
    this.destroy.onDestroy(() => this.clearFile());
    if (!Number.isSafeInteger(this.businessId) || this.businessId <= 0) {
      this.error.set('Business location not found.');
      return;
    }
    this.loading.set(true);
    this.api.getBusinessDetail(this.businessId).pipe(
      takeUntilDestroyed(this.destroy),
      finalize(() => this.loading.set(false)),
    ).subscribe({
      next: ({ data }) => this.business.set(data.business),
      error: (error: Error) => this.error.set(error.message),
    });
  }

  galleryParams(source: PhotoSource) {
    return { location: this.businessId || null, view: 'photos', photoSource: source };
  }

  chooseFile(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    this.clearFile();
    this.uploadError.set('');
    if (!file) return;
    input.value = '';
    if ((file.type && !['image/jpeg', 'image/png'].includes(file.type)) || file.size < 10_240 || file.size > 5 * 1024 * 1024) {
      this.uploadError.set('Choose a JPEG or PNG between 10 KB and 5 MB.');
      return;
    }
    this.selected = file;
    this.previewUrl = URL.createObjectURL(file);
  }

  cancelUpload() {
    if (!this.uploading()) this.returnToGallery(this.returnSource);
  }

  upload() {
    if (!this.selected || !this.business() || this.uploading()) return;
    const form = new FormData();
    form.append('file', this.selected);
    form.append('category', this.category);
    this.uploading.set(true);
    this.uploadError.set('');
    this.api.post<Photo>('/businesses/' + this.businessId + '/photos', form).pipe(
      takeUntilDestroyed(this.destroy),
      finalize(() => this.uploading.set(false)),
    ).subscribe({
      next: ({ message }) => this.returnToGallery('business', message),
      error: (error: Error) => this.uploadError.set(error.message),
    });
  }

  private returnToGallery(source: PhotoSource, message?: string) {
    void this.router.navigate(['/businesses'], {
      queryParams: this.galleryParams(source),
      state: { photoNotice: message },
      replaceUrl: true,
    });
  }

  private clearFile() {
    if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
    this.previewUrl = null;
    this.selected = null;
  }
}
