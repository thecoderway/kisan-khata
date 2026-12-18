export async function fetchFinancialCustomers(request, mode = 'history', options = {}) {
    const statusByMode = {
        transaction: 'active',
        history: 'financial-history',
        policy: 'all',
    };
    const status = statusByMode[mode];
    if (!status) throw new Error('Unsupported financial customer directory mode: ' + mode);

    const query = String(options.query || '').trim();
    const pageSize = [10, 20, 50, 100].includes(Number(options.pageSize))
        ? Number(options.pageSize)
        : 20;
    const params = new URLSearchParams({
        pageSize: String(pageSize),
        page: '1',
        status,
    });
    if (query) params.set('q', query);

    const records = [];
    let page = 1;
    let lastPage = 1;
    do {
        params.set('page', String(page));
        const payload = await request('/customers?' + params.toString(), options.signal
            ? { signal: options.signal }
            : {});
        records.push(...(payload.data || []));
        lastPage = Number(payload.meta?.last_page || 1);
        page += 1;
    } while (options.allPages && !query && page <= lastPage);

    return records;
}

export function customerDisplayLabels(customers, { includeStatus = false } = {}) {
    const nameFor = (customer) => String(
        customer.name_original || customer.name_hi || customer.name_en || ('Customer #' + customer.id)
    ).trim();
    const counts = new Map();

    customers.forEach((customer) => {
        const key = nameFor(customer).toLocaleLowerCase();
        counts.set(key, (counts.get(key) || 0) + 1);
    });

    const labels = customers.map((customer) => {
        const name = nameFor(customer);
        if (counts.get(name.toLocaleLowerCase()) < 2) return name;

        const mobile = String(customer.mobile || '').trim();
        return name + ' · ' + (mobile || ('#' + customer.id));
    });
    const labelCounts = new Map();

    labels.forEach((label) => labelCounts.set(label, (labelCounts.get(label) || 0) + 1));

    return labels.map((label, index) => {
        const uniqueLabel = labelCounts.get(label) > 1
            ? label + ' · #' + customers[index].id
            : label;
        if (!includeStatus) return uniqueLabel;
        if (customers[index].deleted_at) return uniqueLabel + ' (हटाया गया)';
        if (customers[index].status === 'inactive') return uniqueLabel + ' (निष्क्रिय)';
        return uniqueLabel;
    });
}
