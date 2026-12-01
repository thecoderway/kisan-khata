export const dispatchFinancialAction = (name, data, handlers) => {
    switch (name) {
        case 'view-sale':
            handlers.viewSale(data.id);
            return true;
        case 'view-payment':
            handlers.viewPayment(data.id);
            return true;
        case 'revise-sale':
            handlers.reviseSale({ id: data.id, description: data.description || '' });
            return true;
        case 'correct-payment':
            handlers.correctPayment(data);
            return true;
        default:
            return false;
    }
};
