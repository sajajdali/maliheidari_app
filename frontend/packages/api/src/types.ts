export interface ClinicPhone {
  id: string
  label: string
  number: string
  kind: string
  tel: string
  wa?: string | null
}

export interface ClinicInfo {
  name: string
  phone: string
  phone_mobile?: string
  whatsapp?: string
  phones?: ClinicPhone[]
  address: string
  instagram: string
  hours: string
  logo_url: string
  manager_photo_url: string
  clinic_photo_url: string
  app_env?: string
}

export interface ClientProgramSummary {
  id: number
  status: string
  goal: 'lose' | 'maintain' | 'gain'
  starts_on: string
  ends_on: string
  daily_kcal: number
  protein_g: number
  carbs_g: number
  fat_g: number
  fiber_g: number
  days_remaining?: number
  days_total?: number
  package_name?: string | null
  diet_template_name?: string | null
}

export interface ClientUser {
  id: number
  code: string
  first_name: string
  last_name: string
  full_name: string
  mobile: string
  avatar_url?: string | null
  gender: 'female' | 'male' | null
  status: 'no_program' | 'active' | 'expired' | 'blocked'
  has_active_program: boolean
  height_cm: number | null
  chat_enabled: boolean
  program: ClientProgramSummary | null
}

export interface FoodLogItem {
  id?: number
  name: string
  amount: number
  unit: string
  grams: number
  kcal: number
  carbs_g: number
  protein_g: number
  fat_g: number
  fiber_g: number
  user_edited?: boolean
}

export interface FoodLogPhoto {
  id: number
  url: string | null
}

export interface FoodLog {
  id: number
  program_meal_id: number | null
  day: string
  title: string
  method: 'photo' | 'text' | 'manual'
  status: 'analyzing' | 'draft' | 'confirmed'
  total_kcal: number
  carbs_g: number
  protein_g: number
  fat_g: number
  fiber_g: number
  raw_input: string | null
  ai_recommendation: string | null
  logged_at: string | null
  items: FoodLogItem[]
  photos: FoodLogPhoto[]
}

export interface HomeMealSlot {
  id: number
  name: string
  position: number
  kcal_share_pct: number
  kcal_target: number
  window_start: string | null
  window_end: string | null
  state: 'logged' | 'missed' | 'due' | 'upcoming'
  kcal_consumed: number
  logged_kcal: number
  logs: FoodLog[]
}

export interface DailySummary {
  day: string
  kcal_target: number
  kcal_consumed: number
  kcal_remaining: number
  carbs_g: number
  protein_g: number
  fat_g: number
  fiber_g: number
  meals_expected: number
  meals_logged: number
  meals_missed: number
  status: 'none' | 'partial' | 'ok' | 'near' | 'over'
}

export interface WeekDayDot {
  day: string
  status: 'none' | 'partial' | 'ok' | 'near' | 'over' | 'future'
  is_today: boolean
  is_future: boolean
}

export interface TodayHomeResponse {
  day: string
  today: string
  summary: DailySummary
  program: ClientProgramSummary & {
    days_remaining: number
  }
  meals: HomeMealSlot[]
  week_days: WeekDayDot[]
  must_read_article: ArticleSummary | null
  unread_inbox: number
  unread_chat: number
  popups: InboxMessageItem[]
}

export interface CalendarMealSlot {
  id: number
  name: string
  kcal_target: number
  logged_kcal: number
  kcal_consumed?: number
  logged: boolean
  state?: string
  title?: string | null
  logs?: FoodLog[]
}

export interface CalendarDayItem {
  day: string
  status: 'none' | 'partial' | 'ok' | 'near' | 'over' | 'future'
  kcal_consumed: number
  kcal_target: number
  meals_logged: number
  meals_expected: number
  meals: CalendarMealSlot[]
}

export interface ClientInBodySummary {
  scan_date: string | null
  scanned_at?: string | null
  weight_kg: number | null
  height_cm: number | null
  pbf: number | null
  bfm_kg: number | null
  smm_kg: number | null
  ffm_kg: number | null
  bmi: number | null
  bmr_kcal: number | null
  tbw_l: number | null
  visceral_level: number | null
  target_weight_kg: number | null
  weight_control_kg: number | null
  inbody_score: number | null
}

export interface ClientProfileResponse {
  client: ClientUser
  active_program: ClientProgramSummary | null
  latest_inbody: ClientInBodySummary | null
  weights: Array<{ day: string; weight_kg: number }>
  programs: ClientProgramSummary[]
}

export interface PanelClientDetailResponse {
  client: ClientUser & {
    programs?: ClientProgramSummary[]
    inbody_scans?: InBodyScanItem[]
  }
  active_program: (ClientProgramSummary & { days_remaining?: number; compliance_pct?: number }) | null
  weight_summary: {
    first_weight_kg: number | null
    current_weight_kg: number | null
    target_weight_kg: number | null
    total_change_kg: number
    to_target_kg: number | null
    series: Array<{ date: string; recorded_on: string; weight_kg: number; source: string; note?: string | null }>
  }
  summaries_30d: DailySummary[]
  recent_logs: Array<Record<string, unknown>>
  progress_photos: Array<Record<string, unknown>>
  conversation_id: number | null
  latest_otp: LatestOtpInfo | null
}

export interface InboxMessageItem {
  id: number
  kind: string
  title: string
  body: string
  action_url: string | null
  show_as_popup: boolean
  popup_seen_at: string | null
  read_at: string | null
  created_at: string
}

export interface ChatMessageItem {
  id: number
  conversation_id?: number
  sender_type: 'client' | 'staff' | 'system'
  sender_id: number | null
  sender_name?: string | null
  body: string
  photo_url?: string | null
  attachment_url?: string | null
  article?: {
    id: number
    slug: string
    title: string
    read_minutes: number
    category?: string | null
  } | null
  read_at: string | null
  created_at: string
}

export interface LatestOtpInfo {
  id: number
  code: string | null
  status: 'valid' | 'expired' | 'used'
  expires_at: string | null
  expires_in_seconds: number
  created_at: string | null
  used_at: string | null
  attempts: number
}

export interface ArticleSummary {
  id: number
  slug: string
  kind: 'text' | 'video' | 'article' | 'recipe' | 'tip'
  title: string
  summary: string | null
  cover_url?: string | null
  video_url?: string | null
  duration_sec?: number | null
  read_minutes: number
  published_at: string | null
  views_count?: number
  author_name?: string | null
  is_featured_today?: boolean
  status?: 'draft' | 'scheduled' | 'published'
  category_id?: number
  category?: { id: number; name: string; slug: string; color?: string | null } | null
}

export interface ArticleDetail extends ArticleSummary {
  body: string
}

export interface PackageItem {
  id: number
  name: string
  duration_value: number
  duration_unit: 'day' | 'week' | 'month'
  duration_days: number
  price_toman: number
  discount_price_toman: number | null
  is_popular: boolean
  show_in_renew: boolean
  is_active: boolean
  note: string | null
  sales_30d?: number
  active_clients_count?: number
}

export interface FoodCatalogItem {
  id: number
  name: string
  category: string | null
  default_unit: string
  grams_per_unit: number
  kcal_per_100g: number
  carbs_per_100g: number
  protein_per_100g: number
  fat_per_100g: number
  fiber_per_100g: number
}

export interface StaffUser {
  id: number
  name: string
  username: string
  mobile: string | null
  is_owner: boolean
  is_active: boolean
  must_change_password: boolean
  last_login_at?: string | null
  clients_count?: number
  roles: string[]
  permissions: string[]
}

export interface ClientFormField {
  id?: number
  field_key: string
  label: string
  is_visible: boolean
  is_required: boolean
  position: number
}

export interface InBodyScanItem {
  id: number
  client_id: number
  file_name: string | null
  mime_type: string | null
  scan_date: string | null
  scan_time: string | null
  device_model: string | null
  status: 'pending' | 'extracted' | 'needs_review' | 'confirmed'
  photo_url: string | null
  raw_values: Record<string, any> | null
  confidence: Record<string, number> | null
  values: Record<string, any> | null
  edited_fields: string[] | null
  name_on_sheet: string | null
  name_match: boolean | null
  extracted_count: number
  review_count: number
  height_cm: number | null
  age: number | null
  gender: 'female' | 'male' | null
  weight_kg: number | null
  tbw_l: number | null
  protein_kg: number | null
  minerals_kg: number | null
  smm_kg: number | null
  bfm_kg: number | null
  pbf: number | null
  bmi: number | null
  ffm_kg: number | null
  bmr_kcal: number | null
  recommended_kcal: number | null
  visceral_level: number | null
  inbody_score: number | null
  whr: number | null
  ecw_ratio: number | null
  obesity_degree: number | null
  smi: number | null
  target_weight_kg: number | null
  seg_lean_ra_kg?: number | null
  seg_lean_ra_pct?: number | null
  seg_lean_la_kg?: number | null
  seg_lean_la_pct?: number | null
  seg_lean_tr_kg?: number | null
  seg_lean_tr_pct?: number | null
  seg_lean_rl_kg?: number | null
  seg_lean_rl_pct?: number | null
  seg_lean_ll_kg?: number | null
  seg_lean_ll_pct?: number | null
  seg_fat_ra_kg?: number | null
  seg_fat_ra_pct?: number | null
  seg_fat_la_kg?: number | null
  seg_fat_la_pct?: number | null
  seg_fat_tr_kg?: number | null
  seg_fat_tr_pct?: number | null
  seg_fat_rl_kg?: number | null
  seg_fat_rl_pct?: number | null
  seg_fat_ll_kg?: number | null
  seg_fat_ll_pct?: number | null
}
