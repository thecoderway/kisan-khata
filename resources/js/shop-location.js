export function registerShopLocation(Alpine) {
    Alpine.data('shopLocation', () => ({
        stateCode: '',
        districtCode: '',
        subdistrictCode: '',
        villageCode: '',
        states: [],
        districts: [],
        subdistricts: [],
        villages: [],
        baseUrl: '',

        init() {
            this.stateCode = this.$el.dataset.stateCode || '';
            this.districtCode = this.$el.dataset.districtCode || '';
            this.subdistrictCode = this.$el.dataset.subdistrictCode || '';
            this.villageCode = this.$el.dataset.villageCode || '';
            this.baseUrl = this.$el.dataset.baseUrl || '';

            this.loadStates();
        },

        async getOptions(url) {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                throw new Error('स्थान के विकल्प लोड नहीं हो सके।');
            }

            const payload = await response.json();
            return payload.data;
        },

        async loadStates() {
            this.states = await this.getOptions(this.baseUrl);

            if (this.stateCode) {
                await this.loadDistricts(false);
            }
        },

        async loadDistricts(reset = true) {
            if (reset) {
                this.districtCode = '';
                this.subdistrictCode = '';
                this.villageCode = '';
                this.subdistricts = [];
                this.villages = [];
            }

            this.districts = this.stateCode
                ? await this.getOptions(this.baseUrl + '/' + encodeURIComponent(this.stateCode) + '/districts')
                : [];

            if (!reset && this.districtCode) {
                await this.loadSubdistricts(false);
            }
        },

        async loadSubdistricts(reset = true) {
            if (reset) {
                this.subdistrictCode = '';
                this.villageCode = '';
                this.villages = [];
            }

            this.subdistricts = this.stateCode && this.districtCode
                ? await this.getOptions(this.baseUrl + '/' + encodeURIComponent(this.stateCode) + '/districts/' + encodeURIComponent(this.districtCode) + '/subdistricts')
                : [];

            if (!reset && this.subdistrictCode) {
                await this.loadVillages(false);
            }
        },

        async loadVillages(reset = true) {
            if (reset) {
                this.villageCode = '';
            }

            this.villages = this.stateCode && this.districtCode && this.subdistrictCode
                ? await this.getOptions(this.baseUrl + '/' + encodeURIComponent(this.stateCode) + '/districts/' + encodeURIComponent(this.districtCode) + '/subdistricts/' + encodeURIComponent(this.subdistrictCode) + '/villages')
                : [];
        },

        label(item) {
            return item.local_name ? item.local_name + ' (' + item.name + ')' : item.name;
        },
    }));
}
