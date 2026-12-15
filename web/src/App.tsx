
import { useEffect, useState } from 'react';
import {
  applyImport,
  getBatch,
  getImports,
  getRejectsUrl,
  uploadCsv,
  type ImportAction,
  type ImportBatch,
  type ImportRow,
  type ImportSummary,
} from '../services/importApi';
import './App.css';

const actionLabels: ImportAction[] = [
  'create',
  'update',
  'unchanged',
  'skip',
  'conflict',
];

function App() {
  const [file, setFile] = useState<File | null>(null);
  const [batchId, setBatchId] = useState('');
  const [batch, setBatch] = useState<ImportBatch | null>(null);
  const [rows, setRows] = useState<ImportRow[]>([]);
  const [summary, setSummary] = useState<ImportSummary | null>(null);
  const [history, setHistory] = useState<ImportBatch[]>([]);
  const [filter, setFilter] = useState('');
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [loading, setLoading] = useState(false);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');

  async function loadHistory() {
    const result = await getImports();
    setHistory(result.imports);
  }

  async function loadBatch(
    id: string,
    currentPage = 1,
    currentFilter = ''
  ) {
    const result = await getBatch(
      id,
      currentPage,
      currentFilter || undefined
    );

    setBatch(result.batch);
    setRows(result.rows);
    setPage(result.pagination.page);
    setLastPage(result.pagination.last_page);
  }

  useEffect(() => {
    loadHistory().catch((err: Error) => setError(err.message));
  }, []);

  async function handlePreview() {
    if (!file) {
      setError('Please choose a CSV file.');
      return;
    }

    setLoading(true);
    setError('');
    setMessage('');

    try {
      const result = await uploadCsv(file);

      setBatchId(result.batch_id);
      setSummary(result.summary);
      setFilter('');

      await loadBatch(result.batch_id, 1);
      await loadHistory();

      setMessage('CSV preview generated successfully.');
    } catch (err) {
      setError(
        err instanceof Error ? err.message : 'Preview failed.'
      );
    } finally {
      setLoading(false);
    }
  }

  async function handleApply() {
    if (!batchId || !batch) return;

    if (
      !window.confirm(
        `Apply import "${batch.filename}"? This will update the database.`
      )
    ) {
      return;
    }

    setLoading(true);
    setError('');
    setMessage('');

    try {
      const result = await applyImport(batchId);

      setMessage(result.message);

      await loadBatch(batchId, 1, '');
      setSummary({
        create: Number(result.summary.created_count),
        update: Number(result.summary.updated_count),
        unchanged: Number(result.summary.unchanged_count),
        skip: Number(result.summary.skipped_count),
        conflict: Number(result.summary.conflict_count),
      });

      await loadHistory();
    } catch (err) {
      setError(
        err instanceof Error ? err.message : 'Import failed.'
      );
    } finally {
      setLoading(false);
    }
  }

  async function handleFilter(value: string) {
    setFilter(value);
    setPage(1);

    if (batchId) {
      try {
        await loadBatch(batchId, 1, value);
      } catch (err) {
        setError(
          err instanceof Error ? err.message : 'Could not filter rows.'
        );
      }
    }
  }

  async function changePage(nextPage: number) {
    if (!batchId || nextPage < 1 || nextPage > lastPage) return;

    try {
      await loadBatch(batchId, nextPage, filter);
    } catch (err) {
      setError(
        err instanceof Error ? err.message : 'Could not load page.'
      );
    }
  }

  async function openHistory(item: ImportBatch) {
    setBatchId(item.id);
    setSummary({
      create: Number(item.created_count),
      update: Number(item.updated_count),
      unchanged: Number(item.unchanged_count),
      skip: Number(item.skipped_count),
      conflict: Number(item.conflict_count),
    });
    setFilter('');

    try {
      await loadBatch(item.id, 1);
      setMessage(`Showing import: ${item.filename}`);
      setError('');
    } catch (err) {
      setError(
        err instanceof Error ? err.message : 'Could not load import.'
      );
    }
  }

  return (
    <main className="container">
      <header className="header">
        <div>
          <h1>Enrolment Sync</h1>
          <p>Upload, preview and apply enrolment CSV files.</p>
        </div>
      </header>

      {message && <div className="alert success">{message}</div>}
      {error && <div className="alert error">{error}</div>}

      <section className="panel">
        <h2>Upload CSV</h2>

        <div className="upload-row">
          <input
            type="file"
            accept=".csv,text/csv"
            onChange={(event) =>
              setFile(event.target.files?.[0] ?? null)
            }
          />

          <button
            onClick={handlePreview}
            disabled={loading || !file}
          >
            {loading ? 'Please wait...' : 'Upload & Preview'}
          </button>
        </div>

        {file && (
          <p className="muted">
            Selected: {file.name} (
            {(file.size / 1024).toFixed(1)} KB)
          </p>
        )}
      </section>

      {batch && (
        <>
          <section className="panel">
            <div className="section-heading">
              <div>
                <h2>Import Preview</h2>
                <p className="muted">
                  {batch.filename} · {batch.status}
                </p>
              </div>

              <div className="actions">
                <a
                  className="button secondary"
                  href={getRejectsUrl(batch.id)}
                  target="_blank"
                  rel="noreferrer"
                >
                  Download rejected rows
                </a>

                {batch.status === 'previewed' && (
                  <button
                    onClick={handleApply}
                    disabled={loading}
                  >
                    {loading ? 'Applying...' : 'Apply Import'}
                  </button>
                )}
              </div>
            </div>

            {summary && (
              <div className="summary-grid">
                {actionLabels.map((action) => (
                  <div className={`summary-card ${action}`} key={action}>
                    <span>{action}</span>
                    <strong>{summary[action]}</strong>
                  </div>
                ))}
              </div>
            )}
          </section>

          <section className="panel">
            <div className="section-heading">
              <h2>Preview Rows</h2>

              <select
                value={filter}
                onChange={(event) => handleFilter(event.target.value)}
              >
                <option value="">All actions</option>
                {actionLabels.map((action) => (
                  <option value={action} key={action}>
                    {action}
                  </option>
                ))}
              </select>
            </div>

            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>CSV line</th>
                    <th>Action</th>
                    <th>Reason</th>
                    <th>Email</th>
                    <th>Course</th>
                    <th>Role</th>
                  </tr>
                </thead>

                <tbody>
                  {rows.map((row) => (
                    <tr key={row.line_number}>
                      <td>{row.line_number}</td>
                      <td>
                        <span className={`tag ${row.action}`}>
                          {row.action}
                        </span>
                      </td>
                      <td>{row.reason}</td>
                      <td>{String(row.row_data?.email ?? '')}</td>
                      <td>{String(row.row_data?.course_code ?? '')}</td>
                      <td>{String(row.row_data?.role ?? '')}</td>
                    </tr>
                  ))}

                  {rows.length === 0 && (
                    <tr>
                      <td colSpan={6}>No rows found.</td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>

            <div className="pagination">
              <button
                className="secondary"
                disabled={page <= 1}
                onClick={() => changePage(page - 1)}
              >
                Previous
              </button>

              <span>
                Page {page} of {lastPage}
              </span>

              <button
                className="secondary"
                disabled={page >= lastPage}
                onClick={() => changePage(page + 1)}
              >
                Next
              </button>
            </div>
          </section>
        </>
      )}

      <section className="panel">
        <h2>Import History</h2>

        <div className="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Filename</th>
                <th>Status</th>
                <th>Total</th>
                <th>Created</th>
                <th>Updated</th>
                <th>Skipped</th>
                <th>Conflicts</th>
                <th></th>
              </tr>
            </thead>

            <tbody>
              {history.map((item) => (
                <tr key={item.id}>
                  <td>{item.filename}</td>
                  <td>{item.status}</td>
                  <td>{item.total_rows}</td>
                  <td>{item.created_count}</td>
                  <td>{item.updated_count}</td>
                  <td>{item.skipped_count}</td>
                  <td>{item.conflict_count}</td>
                  <td>
                    <button
                      className="small secondary"
                      onClick={() => openHistory(item)}
                    >
                      View
                    </button>
                  </td>
                </tr>
              ))}

              {history.length === 0 && (
                <tr>
                  <td colSpan={8}>No imports yet.</td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </section>
    </main>
  );
}

export default App;
