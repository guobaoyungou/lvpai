<template>
	<block v-if="product.product_type == 4">
		<buydialog-pifa v-if="ggNum == 2" :proid="product[idfield]" @buydialogChange="close" @showLinkChange="openXunjia" :menuindex="menuindex" />
		<buydialog-pifa2 v-else :proid="product[idfield]" @buydialogChange="close" @showLinkChange="openXunjia" :menuindex="menuindex" />
	</block>
	<buydialog v-else :proid="product[idfield]" :btntype="btntype" @addcart="addcart" @buydialogChange="close" :menuindex="menuindex" />
</template>

<script>
	export default {
		props: {
			menuindex: {
				default: -1
			},
			product: {
				type: Object,
				required: true
			},
			btntype: {
				default: 0
			},
			idfield: {
				default: 'id'
			}
		},
		computed: {
			ggNum() {
				if (this.product.product_type == 4) {
					if (this.product.gg_num) {
						return this.product.gg_num;
					} else if (this.product.guigedata) {
						return Object.keys(JSON.parse(this.product.guigedata)).length;
					}
				}
				return 0;
			}
		},
		methods: {
			openXunjia() {
				this.$emit('open-xunjia');
			},
			close() {
				this.$emit('close');
			},
			addcart(e) {
				this.$emit('addcart', e);
			}
		}
	}
</script>

<style>
</style>