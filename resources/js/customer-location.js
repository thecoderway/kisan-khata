export function registerCustomerLocation(Alpine) {
    Alpine.data('customerLocation', (initial = {}, endpoint = '') => ({
        villageCode: initial.village_code || '',
        villageSearch: '',
        villages: [],
        error: '',
        endpoint,
        requestId: 0,

        async request(params) {
            const id = ++this.requestId;
            try {
                const url = new URL(this.endpoint, window.location.origin);
                Object.entries(params).forEach(([key, value]) => url.searchParams.set(key, value));
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(payload.message || 'गाँव की सूची लोड नहीं हो सकी।');
                if (id !== this.requestId) return null;
                this.error = '';
                return payload;
            } catch (error) {
                if (id === this.requestId) this.error = error.message;
                return null;
            }
        },

        async init() {
            if (!this.villageCode) return;
            const payload = await this.request({ code: this.villageCode });
            if (payload?.selected) this.villageSearch = payload.selected.label;
        },

        async searchVillages() {
            const term = this.villageSearch.trim();
            this.villages = [];
            if (term.length < 2) {
                this.requestId++;
                return;
            }
            const payload = await this.request({ q: term });
            if (payload) this.villages = payload.data || [];
        },

        selectVillage(item) {
            this.villageCode = item.code;
            this.villageSearch = item.label;
            this.villages = [];
            this.error = '';
        },

        clearLocation() {
            this.villageCode = '';
            this.villageSearch = '';
            this.villages = [];
            this.requestId++;
            this.error = '';
        },
    }));
}
