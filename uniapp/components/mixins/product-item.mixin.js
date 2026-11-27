const app = getApp();
export default {
	props: {
		menuindex: {
			default: -1
		},
		saleimg: {
			default: ''
		},
		showname: {
			default: 1
		},
		namecolor: {
			default: '#333'
		},
		showprice: {
			default: '1'
		},
		showcost: {
			default: '0'
		},
		showstock: {
			default: '0'
		},
		showsales: {
			default: '1'
		},
		showcart: {
			default: '1'
		},
		cartimg: {
			default: '/static/imgsrc/cart.svg'
		},
		params: {
			default: () => ({})
		},
	},
	data() {
		return {
			pre_url: app.globalData.pre_url,
			btntype: 1,
			currentProduct: {},
			buyDialogOpen: false,
			xunjiaOpen: false,
      canReachBottom: true,
			isLoading: false,
			page: 1,
			hasMore: true,
			dataList: [...this.data]
		}
	},
	mounted() {
		if (this.params.pagination == '1' && this.params.style != 'line') {
			uni.$on('onReachBottom', () => {
				this.loadDataList()
			})
		}
	},
  watch: {
    data(newData) {
      this.dataList = newData;
    }
  },
  destroyed() {
    uni.$off('onReachBottom')
  },
	methods: {
		loadDataList() {
			if (!this.hasMore || this.isLoading || !this.canReachBottom || this.params.pagination == '0') {
				return;
			}
			this.isLoading = true;
      this.canReachBottom = false;
		
			app.post('ApiDesigner/getProductList', {params: this.params, page: this.page+1}, (res) => {
				this.isLoading = false;
				if (res.status == 1) {
					this.dataList = this.dataList.concat(res.data);
					++this.page;
					this.hasMore = res.data.length > 0;
				}
        setTimeout(() => {
          this.canReachBottom = true;
        }, 200)
			})
		},
		openBuyDialog(e) {
			this.currentProduct = e.currentTarget.dataset.product;
			this.buyDialogOpen = true;
		},
		closeBuyDialog() {
			this.currentProduct = {};
			this.buyDialogOpen = false;
		},
		addcart(e) {
			this.$emit('addcart');
			this.$emit('getprolist', e);
		},
		openXunjia(e) {
			this.currentProduct = e.currentTarget.dataset.product;
			this.xunjiaOpen = true;
		},
		closeXunjia() {
			this.xunjiaOpen = false;
		},
		toDetail(key) {
			var item = this.data[key];
			var id = item[this.idfield];
			var url = '/pagesM/shop/product?id=' + id; //默认链接
			//来自商品柜
			if (item.device_id) {
				var dgid = item.id;
				var deviceno = item.device_no;
				var lane = item.goods_lane;
				var prodata = id + ',' + item.ggid + ',' + item.stock;
				var devicedata = deviceno + ',' + lane;
				url = url + '&dgprodata=' + prodata + '&devicedata=' + devicedata;
			}
			app.goto(url);
		}
	}
}