/**
 * Shapes returned by the controllers. These are deliberately explicit rather
 * than mirrors of the database so that schema changes do not ripple into pages.
 */

export type Tone = 'neutral' | 'info' | 'success' | 'warning' | 'danger';

export type Option = {
    value: string;
    label: string;
    description?: string;
    tone?: Tone;
};

export type IdName = {
    id: number;
    name: string;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
};

export type ServiceUnitRow = {
    id: number;
    code: string;
    name: string;
    description: string | null;
    is_active: boolean;
    units_count: number;
    /** Units whose access is open; shown to the Super Admin when some are closed. */
    open_units_count?: number;
    manager?: string | null;
};

export type UnitRow = {
    id: number;
    code: string;
    name: string;
    type: string;
    type_label: string;
    /** Kontrak: kit_11 | kit_6, null when not set yet. */
    contract: string | null;
    contract_label: string | null;
    status: string;
    status_label: string;
    status_tone: Tone;
    installed_capacity_mw: string | null;
    location: string | null;
    /** Akses unit dibuka: a closed unit is hidden everywhere but in this menu. */
    is_active: boolean;
    /** Operators of the unit fill the Operasi inputs (off for containerized units). */
    operator_pengusahaan?: boolean;
    /** TL structure: terpisah | ophar (TL Ophar) | containerized (no TL, led by the Project Leader). */
    tl_structure?: string;
    tl_structure_label?: string;
    service_unit_id: number | null;
    service_unit: string | null;
    machines_count?: number | null;
    machines_capacity?: string | null;
};

export type MachineRow = {
    id: number;
    name: string;
    merk?: string | null;
    type: string | null;
    fuel_type: string | null;
    serial_number: string | null;
    engine_hp?: string | null;
    engine_rpm?: number | null;
    tahun_pembuatan?: number | null;
    tahun_operasi?: number | null;
    trafo_merk?: string | null;
    trafo_tegangan?: string | null;
    trafo_kapasitas_kva?: string | number | null;
    sistem?: string | null;
    tegangan_jaringan?: string | null;
    daya_mampu_gross_kw?: string | number | null;
    daya_mampu_netto_kw?: string | number | null;
    daya_mampu_slo_kw?: string | number | null;
    daya_mampu_pasok_kw?: string | number | null;
    status_pembangkit?: string | null;
    slo_expired_at?: string | null;
    generator_merk?: string | null;
    generator_type?: string | null;
    generator_serial_number?: string | null;
    generator_volt?: number | null;
    generator_kva?: string | null;
    generator_cos_phi?: string | null;
    capacity_kw: string | null;
    kwh_faktor_kali_produksi?: string | null;
    kwh_faktor_kali_ps?: string | null;
    is_active: boolean;
    unit_id: number;
    unit: string | null;
    lubricant_type_ids?: number[];
    lubricant_types?: string[];
};

/** A lubricant type option, tagged with its owning unit for client filtering. */
export type LubricantOption = {
    id: number;
    name: string;
    unit_id: number;
};

export type EmployeeRow = {
    id: number;
    name: string;
    nip: string | null;
    position: string | null;
    division?: string | null;
    user_id?: number | null;
    user?: string | null;
    is_active: boolean;
    unit_id: number | null;
    unit: string | null;
    service_unit_id?: number | null;
    service_unit?: string | null;
    signature_url?: string | null;
    has_signature?: boolean;
    regu?: string | null;
    is_shift_leader?: boolean;
    contract_status?: string | null;
    contract_status_label?: string | null;
    education_level?: string | null;
    education_level_label?: string | null;
};

/** The employee of the edit form: with the personal data the list never carries. */
export type EmployeeDetail = EmployeeRow & {
    address: string | null;
    id_card_number: string | null;
    npwp: string | null;
    personal_email: string | null;
    phone: string | null;
    notes: string | null;
    bpjs_kpj: string | null;
    bpjs_member_code: string | null;
    bpjs_health_number: string | null;
    dplk_account_number: string | null;
    diploma_url: string | null;
    certificates: {
        id: number;
        name: string;
        /** yyyy-mm-dd */
        valid_until: string | null;
        url: string | null;
    }[];
};

export type EmployeeFormOptions = {
    units: IdName[];
    service_units?: IdName[];
    users?: IdName[];
    contract_statuses: { value: string; label: string }[];
    education_levels: { value: string; label: string }[];
    max_document_kb: number;
    max_request_kb: number;
};

export type RoleRow = {
    id: number;
    name: string;
    display_name: string;
    scope: string;
    scope_label: string;
    description: string | null;
    is_system: boolean;
    permissions_count: number;
    assignments_count: number;
};

export type AssignmentRow = {
    id: number;
    role_id: number;
    role: string;
    scope_label: string;
};

export type UserRow = {
    id: number;
    name: string;
    employee_id: string | null;
    email: string;
    position: string | null;
    phone: string | null;
    is_active: boolean;
    regu?: string | null;
    is_shift_leader?: boolean;
    employee_record_id?: number | null;
    last_login_at: string | null;
    created_at: string | null;
    assignments: AssignmentRow[];
};

export type ActivityRow = {
    id: number;
    event: string;
    event_label: string;
    tone: Tone;
    description: string;
    user: { id: number; name: string; email: string } | null;
    unit: string | null;
    ip_address: string | null;
    properties: Record<string, unknown> | null;
    created_at: string | null;
};

export type PermissionGroupOption = {
    value: string;
    label: string;
    permissions: { name: string; label: string }[];
};
