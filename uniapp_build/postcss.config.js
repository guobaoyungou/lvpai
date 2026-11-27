module.exports = {
  parser: 'postcss-comment',
  plugins: [
    require('autoprefixer'),
    require('@dcloudio/vue-cli-plugin-uni/packages/postcss')
  ]
}
