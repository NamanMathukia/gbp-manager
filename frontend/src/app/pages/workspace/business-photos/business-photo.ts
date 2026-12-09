// Shared Google gallery types and photo category labels.
export interface Photo {
  id: string;
  url: string | null;
  thumbnail_url: string | null;
  category: string | null;
  description: string | null;
  contributor: string | null;
  created_at: string | null;
}
export type PhotoSource = 'business' | 'customers';

export const photoCategories: Record<string, string> = {
  ADDITIONAL: 'General photo', EXTERIOR: 'Exterior', INTERIOR: 'Interior', PRODUCT: 'Product',
  AT_WORK: 'At work', TEAMS: 'Team', FOOD_AND_DRINK: 'Food and drink', MENU: 'Menu',
  COMMON_AREA: 'Common area', ROOMS: 'Rooms', COVER: 'Cover', PROFILE: 'Profile', LOGO: 'Logo',
};
export const uploadPhotoCategories = Object.keys(photoCategories).filter(value => !['COVER', 'PROFILE', 'LOGO'].includes(value));
