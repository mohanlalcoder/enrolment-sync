
const API = '/api';

export type ImportAction =
  | 'create'
  | 'update'
  | 'unchanged'
  | 'skip'
  | 'conflict';

export interface ImportSummary {
  create: number;
  update: number;
  unchanged: number;
  skip: number;
  conflict: number;
}

export interface ImportRow {
  line_number: number;
  action: ImportAction;
  reason: string;
  row_data: Record<string, unknown>;
}

export interface ImportBatch {
  id: string;
  filename: string;
  status: string;
  total_rows: number;
  created_count: number;
  updated_count: number;
  unchanged_count: number;
  skipped_count: number;
  conflict_count: number;
  created_at: string;
}

export interface PreviewResponse {
  message: string;
  batch_id: string;
  filename: string;
  status: string;
  summary: ImportSummary;
}

export interface BatchResponse {
  batch: ImportBatch;
  rows: ImportRow[];
  pagination: {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
  };
}

async function request<T>(
  url: string,
  options?: RequestInit
): Promise<T> {
  const response = await fetch(`${API}${url}`, options);

  const data = await response.json();

  if (!response.ok) {
    throw new Error(data.message || 'Request failed.');
  }

  return data as T;
}

export async function uploadCsv(
  file: File
): Promise<PreviewResponse> {
  const formData = new FormData();
  formData.append('file', file);

  return request<PreviewResponse>('/imports/preview', {
    method: 'POST',
    body: formData,
  });
}

export async function getBatch(
  id: string,
  page = 1,
  action?: string
): Promise<BatchResponse> {
  const params = new URLSearchParams({
    page: String(page),
    per_page: '10',
  });

  if (action) {
    params.set('action', action);
  }

  return request<BatchResponse>(
    `/imports/${id}?${params.toString()}`
  );
}

export async function applyImport(
  id: string
): Promise<{ message: string; summary: ImportBatch }> {
  return request(`/imports/${id}/apply`, {
    method: 'POST',
  });
}

export async function getImports(): Promise<{
  imports: ImportBatch[];
  pagination: {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
  };
}> {
  return request('/imports');
}

export function getRejectsUrl(id: string): string {
  return `${API}/imports/${id}/rejects`;
}
