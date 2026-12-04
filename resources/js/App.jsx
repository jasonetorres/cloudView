import { useEffect, useState } from 'react';
import { api, download, readConfig } from './api.js';

const config = readConfig();

const emptyForm = {
    driver: 'pgsql',
    host: '',
    port: '',
    database: '',
    username: '',
    password: '',
};

function display(value) {
    if (value === null || value === undefined) {
        return 'null';
    }

    if (typeof value === 'object') {
        return JSON.stringify(value);
    }

    return String(value);
}

export default function App() {
    const [status, setStatus] = useState('checking');
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [busy, setBusy] = useState(false);
    const [showPassword, setShowPassword] = useState(false);
    const [form, setForm] = useState(emptyForm);
    const [connection, setConnection] = useState(null);
    const [tables, setTables] = useState([]);
    const [selected, setSelected] = useState('');
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(config.perPage || 25);
    const [search, setSearch] = useState('');
    const [appliedSearch, setAppliedSearch] = useState('');
    const [filterColumn, setFilterColumn] = useState('');
    const [filterValue, setFilterValue] = useState('');
    const [appliedFilter, setAppliedFilter] = useState(null);
    const [sort, setSort] = useState('');
    const [direction, setDirection] = useState('asc');
    const [result, setResult] = useState(null);

    useEffect(() => {
        let cancelled = false;

        api('/session').then((response) => {
            if (cancelled) {
                return;
            }

            if (response.status === 404) {
                setStatus('disabled');
                return;
            }

            if (response.status === 403) {
                setStatus('forbidden');
                return;
            }

            if (response.ok && response.body?.connected) {
                const names = response.body?.tables || [];
                setConnection(response.body?.connection || null);
                setTables(names);
                setSelected(names[0] || '');
                setStatus('connected');
                return;
            }

            setStatus('disconnected');

            if (!response.ok && response.message) {
                setError(response.message);
            }
        }).catch(() => {
            if (!cancelled) {
                setStatus('disconnected');
                setError('The browser could not reach CloudView.');
            }
        });

        return () => {
            cancelled = true;
        };
    }, []);

    useEffect(() => {
        if (status !== 'connected' || !selected) {
            return undefined;
        }

        let cancelled = false;
        setBusy(true);

        const query = {
            page,
            per_page: perPage,
            search: appliedSearch,
            sort,
            direction,
        };

        if (appliedFilter?.column && appliedFilter.value) {
            query.filters = { [appliedFilter.column]: appliedFilter.value };
        }

        api(`/tables/${encodeURIComponent(selected)}`, { query }).then((response) => {
            if (cancelled) {
                return;
            }

            if (!response.ok) {
                setResult(null);
                setError(response.message);
                return;
            }

            setResult(response.body);
            setError('');
        }).catch(() => {
            if (!cancelled) {
                setError('Could not load that table.');
            }
        }).finally(() => {
            if (!cancelled) {
                setBusy(false);
            }
        });

        return () => {
            cancelled = true;
        };
    }, [status, selected, page, perPage, appliedSearch, appliedFilter, sort, direction]);

    function updateField(event) {
        const { name, value } = event.target;
        setForm((current) => ({ ...current, [name]: value }));
    }

    async function connect(body) {
        setBusy(true);
        setError('');
        setNotice('');

        const response = await api('/connect', { method: 'POST', body });

        if (!response.ok) {
            setBusy(false);
            setError(response.message);
            return;
        }

        const tablesResponse = await api('/tables');
        setBusy(false);

        if (!tablesResponse.ok) {
            setError(tablesResponse.message);
            return;
        }

        const names = tablesResponse.body?.tables || [];
        setConnection(tablesResponse.body?.connection || response.body?.connection || null);
        setTables(names);
        setSelected(names[0] || '');
        setPage(1);
        setResult(null);
        setForm((current) => ({ ...current, password: '' }));
        setStatus('connected');
        setNotice(names.length ? `${names.length} visible tables.` : 'Connected. No visible tables.');
    }

    function submitForm(event) {
        event.preventDefault();
        const sqlite = form.driver === 'sqlite';

        if (!form.database.trim() || (!sqlite && (!form.host.trim() || !form.username.trim()))) {
            setError(sqlite
                ? 'Enter the SQLite file path on the server.'
                : 'Host, database, and username are required.');
            return;
        }

        connect({
            driver: form.driver,
            host: sqlite ? undefined : form.host,
            port: sqlite || form.port === '' ? undefined : Number(form.port),
            database: form.database,
            username: sqlite ? undefined : form.username,
            password: sqlite ? undefined : form.password,
        });
    }

    async function disconnect() {
        setBusy(true);
        await api('/disconnect', { method: 'POST', body: {} });
        setBusy(false);
        setStatus('disconnected');
        setConnection(null);
        setTables([]);
        setSelected('');
        setResult(null);
        setNotice('');
        setError('');
    }

    function chooseTable(name) {
        setSelected(name);
        setPage(1);
        setSort('');
        setDirection('asc');
        setAppliedSearch('');
        setSearch('');
        setAppliedFilter(null);
        setFilterColumn('');
        setFilterValue('');
    }

    function applySearch(event) {
        event.preventDefault();
        setPage(1);
        setAppliedSearch(search.trim());
    }

    function applyFilter(event) {
        event.preventDefault();

        if (!filterColumn || !filterValue.trim()) {
            setAppliedFilter(null);
        } else {
            setAppliedFilter({ column: filterColumn, value: filterValue.trim() });
        }

        setPage(1);
    }

    function toggleSort(column) {
        if (column.masked) {
            return;
        }

        if (sort === column.name) {
            setDirection((current) => (current === 'asc' ? 'desc' : 'asc'));
        } else {
            setSort(column.name);
            setDirection('asc');
        }

        setPage(1);
    }

    async function exportTable(format) {
        setError('');

        try {
            const query = {
                search: appliedSearch,
                sort,
                direction,
            };

            if (appliedFilter?.column && appliedFilter.value) {
                query.filters = { [appliedFilter.column]: appliedFilter.value };
            }

            await download(`/tables/${encodeURIComponent(selected)}/export/${format}`, query, `${selected}.${format}`);
        } catch (exportError) {
            setError(exportError.message);
        }
    }

    const columns = result?.columns || [];
    const rows = result?.data || [];
    const meta = result?.meta;
    const sqlite = form.driver === 'sqlite';

    return (
        <main className="shell">
            <header className="top">
                <div>
                    <h1 className="wordmark">CloudView</h1>
                    <p className="sub">Read-only table browser. Sensitive columns stay masked.</p>
                </div>
                {status === 'connected' && (
                    <button className="btn" type="button" onClick={disconnect} disabled={busy}>Disconnect</button>
                )}
            </header>

            {error && <div className="banner error" role="alert">{error}</div>}
            {notice && <div className="banner ok">{notice}</div>}

            {status === 'checking' && <p className="status">Checking the saved session…</p>}
            {status === 'disabled' && (
                <section className="card">
                    <h2>CloudView is off</h2>
                    <p>It is available when APP_ENV=local. Set CLOUDVIEW_ENABLED=true and a viewCloudview gate before using it anywhere else.</p>
                </section>
            )}
            {status === 'forbidden' && (
                <section className="card">
                    <h2>Access denied</h2>
                    <p>The viewCloudview gate rejected this request.</p>
                </section>
            )}

            {status === 'disconnected' && (
                <section className="card">
                    <h2>Connect</h2>
                    <p className="note">
                        Use a read-only database user. The password is encrypted into your session and is not written to a file.
                        SQLite paths are on the Laravel server, not this computer. A failed login will not open the application&apos;s default database.
                    </p>
                    <form onSubmit={submitForm}>
                        <div className="grid">
                            <label>
                                Driver
                                <select name="driver" value={form.driver} onChange={updateField}>
                                    <option value="pgsql">PostgreSQL</option>
                                    <option value="mysql">MySQL</option>
                                    <option value="sqlite">SQLite</option>
                                    <option value="sqlsrv">SQL Server</option>
                                </select>
                            </label>
                            <label>
                                {sqlite ? 'SQLite file path' : 'Database'}
                                <input
                                    name="database"
                                    value={form.database}
                                    onChange={updateField}
                                    autoComplete="off"
                                    placeholder={sqlite ? '/path/on/server/database.sqlite' : 'main'}
                                />
                            </label>
                            {!sqlite && (
                                <>
                                    <label>
                                        Host
                                        <input
                                            name="host"
                                            value={form.host}
                                            onChange={updateField}
                                            autoComplete="off"
                                            placeholder="your-instance.region.pg.laravel.cloud"
                                        />
                                    </label>
                                    <label>
                                        Port
                                        <input
                                            name="port"
                                            value={form.port}
                                            onChange={updateField}
                                            inputMode="numeric"
                                            placeholder={form.driver === 'mysql' ? '3306' : form.driver === 'sqlsrv' ? '1433' : '5432'}
                                        />
                                    </label>
                                    <label>
                                        Username
                                        <input
                                            name="username"
                                            value={form.username}
                                            onChange={updateField}
                                            autoComplete="off"
                                            placeholder="cloudview_readonly"
                                        />
                                    </label>
                                    <label>
                                        Password
                                        <span className="password">
                                            <input
                                                name="password"
                                                type={showPassword ? 'text' : 'password'}
                                                value={form.password}
                                                onChange={updateField}
                                                autoComplete="off"
                                                placeholder="read-only password"
                                            />
                                            <button
                                                className="btn"
                                                type="button"
                                                aria-pressed={showPassword}
                                                onClick={() => setShowPassword((current) => !current)}
                                            >
                                                {showPassword ? 'Hide' : 'Show'}
                                            </button>
                                        </span>
                                    </label>
                                </>
                            )}
                        </div>
                        <div className="toolbar" style={{ marginTop: 12 }}>
                            <button className="btn primary" type="submit" disabled={busy}>Connect</button>
                            {config.preset && (
                                <button className="btn" type="button" disabled={busy} onClick={() => connect({ use_preset: true })}>
                                    Use server preset
                                </button>
                            )}
                            {config.allowApplication && (
                                <button className="btn" type="button" disabled={busy} onClick={() => connect({ use_application_connection: true })}>
                                    Use application database
                                </button>
                            )}
                        </div>
                    </form>
                </section>
            )}

            {status === 'connected' && (
                <>
                    <section className="card">
                        <div className="toolbar">
                            <span className="pill">read-only</span>
                            <span>
                                {connection?.driver || 'database'}
                                {connection?.database ? ` · ${connection.database}` : ''}
                                {connection?.host ? ` · ${connection.host}` : ''}
                            </span>
                        </div>
                        <div className="toolbar" style={{ marginTop: 12 }}>
                            <label>
                                Table
                                <select value={selected} onChange={(event) => chooseTable(event.target.value)}>
                                    {tables.length === 0 && <option value="">No visible tables</option>}
                                    {tables.map((table) => <option key={table} value={table}>{table}</option>)}
                                </select>
                            </label>
                        </div>
                    </section>

                    {selected && (
                        <section className="card">
                            <form className="filters" onSubmit={applySearch}>
                                <label>
                                    Search
                                    <input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Visible text columns" />
                                </label>
                                <button className="btn" type="submit">Search</button>
                            </form>
                            <form className="filters" onSubmit={applyFilter} style={{ marginTop: 8 }}>
                                <label>
                                    Filter column
                                    <select value={filterColumn} onChange={(event) => setFilterColumn(event.target.value)}>
                                        <option value="">Any</option>
                                        {columns.filter((column) => !column.masked).map((column) => (
                                            <option key={column.name} value={column.name}>{column.name}</option>
                                        ))}
                                    </select>
                                </label>
                                <label>
                                    Contains
                                    <input value={filterValue} onChange={(event) => setFilterValue(event.target.value)} />
                                </label>
                                <button className="btn" type="submit">Apply filter</button>
                                <button
                                    className="btn"
                                    type="button"
                                    onClick={() => {
                                        setAppliedFilter(null);
                                        setFilterColumn('');
                                        setFilterValue('');
                                        setAppliedSearch('');
                                        setSearch('');
                                        setPage(1);
                                    }}
                                >
                                    Clear
                                </button>
                            </form>
                            <div className="exports" style={{ marginTop: 12 }}>
                                {['csv', 'xlsx', 'json', 'pdf'].map((format) => (
                                    <button key={format} className="btn" type="button" onClick={() => exportTable(format)}>
                                        Export {format.toUpperCase()}
                                    </button>
                                ))}
                            </div>
                            {busy && <p className="status">Loading…</p>}
                            <div className="table-wrap" style={{ marginTop: 12 }}>
                                <table>
                                    <thead>
                                        <tr>
                                            {columns.map((column) => (
                                                <th key={column.name} className={column.masked ? 'masked' : undefined}>
                                                    <button type="button" onClick={() => toggleSort(column)} disabled={column.masked}>
                                                        {column.name}
                                                        {sort === column.name ? (direction === 'asc' ? ' ↑' : ' ↓') : ''}
                                                    </button>
                                                    {column.masked && <span className="badge">masked</span>}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {rows.length === 0 && (
                                            <tr>
                                                <td colSpan={Math.max(columns.length, 1)}>No rows.</td>
                                            </tr>
                                        )}
                                        {rows.map((row, index) => (
                                            <tr key={`${meta?.from || 1}-${index}`}>
                                                {columns.map((column) => {
                                                    const value = row[column.name];
                                                    const empty = value === null || value === undefined;

                                                    return (
                                                        <td key={column.name} className={column.masked ? 'masked' : undefined}>
                                                            <span className={empty ? 'null' : undefined}>{display(value)}</span>
                                                        </td>
                                                    );
                                                })}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <div className="pager" style={{ marginTop: 12 }}>
                                <button className="btn" type="button" disabled={busy || !meta || meta.current_page <= 1} onClick={() => setPage((current) => Math.max(1, current - 1))}>
                                    Previous
                                </button>
                                <span>
                                    Page {meta?.current_page || 1} of {meta?.last_page || 1}
                                    {typeof meta?.total === 'number' ? ` · ${meta.total} rows` : ''}
                                </span>
                                <button className="btn" type="button" disabled={busy || !meta || meta.current_page >= meta.last_page} onClick={() => setPage((current) => current + 1)}>
                                    Next
                                </button>
                                <label>
                                    Per page
                                    <select
                                        value={perPage}
                                        onChange={(event) => {
                                            setPerPage(Number(event.target.value));
                                            setPage(1);
                                        }}
                                    >
                                        {[10, 25, 50, 100].map((size) => <option key={size} value={size}>{size}</option>)}
                                    </select>
                                </label>
                            </div>
                        </section>
                    )}
                </>
            )}
        </main>
    );
}
