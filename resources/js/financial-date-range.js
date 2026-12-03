const formatDate = (value) => [
    value.getFullYear(),
    String(value.getMonth() + 1).padStart(2, '0'),
    String(value.getDate()).padStart(2, '0'),
].join('-');

export const financialDateRange = (period, now = new Date()) => {
    const year = now.getFullYear();
    const month = now.getMonth();

    switch (period) {
        case 'today':
            return { from: formatDate(now), to: formatDate(now) };
        case 'this_month':
            return {
                from: formatDate(new Date(year, month, 1)),
                to: formatDate(new Date(year, month + 1, 0)),
            };
        case 'last_3_months':
            return {
                from: formatDate(new Date(year, month - 2, 1)),
                to: formatDate(new Date(year, month + 1, 0)),
            };
        case 'last_6_months':
            return {
                from: formatDate(new Date(year, month - 5, 1)),
                to: formatDate(new Date(year, month + 1, 0)),
            };
        case 'this_year':
            return {
                from: formatDate(new Date(year, 0, 1)),
                to: formatDate(new Date(year, 11, 31)),
            };
        case 'last_2_years':
            return {
                from: formatDate(new Date(year - 1, 0, 1)),
                to: formatDate(new Date(year, 11, 31)),
            };
        default:
            return null;
    }
};
