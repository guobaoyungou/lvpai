<template>
  <view class="game-stage">
    <!-- #ifndef MP-ALIPAY -->
    <view v-show="canvasVisible">
    <!-- #endif -->
    <!-- #ifdef MP-ALIPAY -->
    <view v-if="canvasVisible">
    <!-- #endif -->
      <canvas canvas-id="game-stage" id="game-stage" class="canvas"
        :style="{width: `${canvasWidth}px`, height: `${canvasHeight}px`,backgroundImage: `url(${levelBackground})`}"
        @tap="hitDart" />
      <!-- 标靶 -->
      <image :src="gameTarget.image" class="target" :style="{
          width: gameTarget.radius * 2 + 'px',
          height: gameTarget.radius * 2 + 'px',
          left: (gameTarget.x - gameTarget.radius) + 'px',
          top: (gameTarget.y - gameTarget.radius) + 'px',
          transform: `rotate(${rotatedRadian}rad)`
      }" />
      <view v-show="levelCountdown" class="countdown"
        :style="{ background: `conic-gradient(#e5e5e5 ${countdown}%, ${t('color1')} ${countdown}% 100%)` }">
        <view class="content">
          <text>{{levelCountdown}}</text>
        </view>
      </view>
    </view>

    <!-- #ifndef MP-ALIPAY -->
    <image v-show="levelSplashVisible && levelSplash" :src="levelSplash" mode="aspectFill" class="fullscreen"></image>
    <image v-show="levelGameOverVisible && levelGameOver" :src="levelGameOver" mode="aspectFill" class="fullscreen">
    <!-- #endif -->
    <!-- #ifdef MP-ALIPAY -->
    <image v-if="levelSplashVisible && levelSplash" :src="levelSplash" mode="aspectFill" class="fullscreen"></image>
    <image v-if="levelGameOverVisible && levelGameOver" :src="levelGameOver" mode="aspectFill" class="fullscreen">
    <!-- #endif -->
    </image>
  </view>
</template>

<script>
  const DART_WIDTH = 20;
  // 游戏标靶
  class GameTarget {
    constructor(x, y, radius, image) {
      this.x = x;
      this.y = y;
      this.radius = radius;
      this.image = image;
      this.radian = 0
    }
    updateImage(image) {
      this.image = image
    }
    update(radian) {
      this.radian += radian;
    }
    paint(context) {
      context.save();
      context.translate(this.x, this.y);
      context.rotate(this.radian);
      context.drawImage(this.image, -this.radius, -this.radius, this.radius * 2, this.radius * 2)
      context.restore();
    }
  }
  // 等待发射的飞镖
  class HittingDart {
    constructor(x, y, image, target) {
      this.x = x;
      this.y = y;
      this.originY = y;
      this.image = image
      this.target = target
    }
    update(speed) {
      if (this.y < this.originY && (this.y) > (this.target.y + this.target.radius)) {
        if (this.y - speed < this.target.y + this.target.radius) {
          this.y = this.target.y + this.target.radius;
        } else {
          this.y -= speed;
        }
      }
    }
    destroy() {
      this.destroyed = true
    }
    paint(context) {
      if (this.destroyed) {
        return
      }
      context.save();
      context.drawImage(this.image.src, this.x - this.image.width / 2, this.y, this
        .image.width, this.image.height)
      context.restore();
    }
  }
  // 排队中的飞镖
  class QueuedDart {
    constructor(x, y, image) {
      this.x = x;
      this.y = y;
      this.image = image
    }
    paint(context) {
      context.save();
      context.translate(this.x, this.y);
      context.rotate(Math.PI / 180 * 90);
      context.drawImage(this.image.src, -this.image.width / 4, -this.image.height / 4, this.image.width / 2,
        this.image.height / 2)
      context.restore();
    }
  }
  // 击中标靶的飞镖
  class HitDart {
    constructor(radian, image, target) {
      this.radian = radian
      this.image = image
      this.target = target
      this.resetPosition();
    }
    update(radian) {
      this.radian += radian;
      this.resetPosition();
    }
    resetPosition() {
      this.x = this.target.x + this.target.radius * Math.cos(this.radian);
      this.y = this.target.y + this.target.radius * Math.sin(this.radian);
      this.boundaryY = this.target.y + (this.target.radius + this.image.height) * Math.sin(this.radian);
    }
    paint(context) {
      context.save();
      context.translate(this.x, this.y);
      context.rotate(this.radian - Math.PI / 2);
      context.drawImage(this.image.src, -this.image.width / 2, 0, this.image.width, this.image.height)
      context.restore();
    }
  }
  export default {
    props: {
      levelOptions: {
        type: Array,
        required: true
      },
      defaultRotationSpeed: {
        type: Number,
        default: 0.03
      },
      bulletSpeed: {
        type: Number,
        default: 12
      }
    },
    data() {
      return {
        canvasVisible: false,
        canvasWidth: 0,
        canvasHeight: 0,
        canvasContext: null,
        gameTarget: null,
        targetX: 0,
        targetY: 0,
        targetRadius: 0,
        rotationSpeed: 0.03,
        rotatedRadian: 0,
        hittingDart: null,
        queuedDarts: [],
        hitDarts: [],
        level: 1,
        /*游戏当前关卡*/
        isPause: false,
        /*游戏当前是否处于暂停状态, 可通过gamePause方法暂停, 只读*/
        isOver: true,
        /*当前游戏是否已经结束,只读*/
        isCanTap: true,
        /*当前游戏Canvas是否可以点击,只读*/
        availableDarts: 0, // 可用的飞镖数量
        formattedDartImage: {},
        levelBackground: '',
        levelSplash: '',
        levelSplashVisible: false,
        levelGameOver: '',
        levelGameOverVisible: false,
        levelCountdown: 0,
        levelDuration: 0,
        systemColor: '',
        levelTimer: null
      }
    },
    mounted() {
      this.initialize()
    },
    beforeDestroy() {
      // 清除倒计时
      if (this.levelTimer) {
        clearInterval(this.levelTimer);
        this.levelTimer = null;
      }
    },
    computed: {
      countdown() {
        return this.levelCountdown / this.levelDuration * 100;
      }
    },
    methods: {
      // 初始化
      initialize() {
        // 获取窗体数据
        // #ifndef MP-TOUTIAO
        const windowInfo = uni.getWindowInfo();
        // #endif
        // #ifdef MP-TOUTIAO
        const windowInfo = tt.getSystemInfoSync();
        // #endif
        //canvas宽度
        this.canvasWidth = windowInfo.windowWidth;
        //canvas高度
        this.canvasHeight = windowInfo.windowHeight;
        // 调整canvas宽度
        this.canvasWidth = (this.canvasWidth / this.canvasHeight > 0.70) ? this.canvasHeight * 0.70 : this
          .canvasWidth;
        this.systemColor = this.t('color1');
      },
      initializeHittingDart() {
        const dartX = this.canvasWidth / 2;
        const dartY = this.canvasHeight * 0.95 - this.formattedDartImage.height;
        this.hittingDart = new HittingDart(dartX, dartY, this.formattedDartImage, this.gameTarget)
      },
      context() {
        if (!this.canvasContext) {
          // #ifndef MP-ALIPAY
          this.canvasContext = uni.createCanvasContext('game-stage', this)
          // #endif
          // #ifdef MP-ALIPAY
          this.canvasContext = my.createCanvasContext('game-stage');
          // #endif
        }
        return this.canvasContext;
      },
      // 开启游戏
      startGame() {
        this.level = 1;
        this.levelGameOverVisible = false;
        this.isPause = false;
        this.isOver = false;
        this.isCanTap = true;
        this.levelChange();
        this.update();
      },
      pauseGame() {
        this.isCanTap = false;
        this.isPause = true;
      },
      stopGame() {
        this.canvasVisible = false;
        this.isOver = true;
        this.isCanTap = false;
      },
      continueGame(resetLevel, levelOption) {
        if (!this.isPause) return;
        this.isPause = false;
        this.isCanTap = true;
        if (this.isOver || resetLevel) {
          this.levelChange(levelOption);
          this.isOver = false;
        }
        this.update();
      },
      overGame() {
        // 清除倒计时
        if (this.levelTimer) {
          clearInterval(this.levelTimer);
          this.levelTimer = null;
        }
        this.canvasVisible = false;
        this.isOver = true;
        this.isCanTap = false;
        this.levelGameOverVisible = true;
        // 分发事件
        this.$emit('game-over', this.level);
      },
      update() {
        if (!this.isPause && !this.isOver) {
          this.rotatedRadian += this.rotationSpeed;
          // 更新击中的飞镖
          this.hitDarts.forEach(dart => {
            dart.update(this.rotationSpeed);
            dart.radian += this.rotationSpeed;
          })
          // 更新射出的飞镖
          this.hittingDart?.update(this.bulletSpeed);
          if (!this.isCanTap) {
            if (this.hittingDart.y <= this.gameTarget.y + this.gameTarget.radius + this.formattedDartImage
              .height) {
              if (this.checkCollision(this.hittingDart)) {
                this.overGame();
              } else if (this.hittingDart.y <= this.gameTarget.y + this.gameTarget.radius) {
                this.hittingDart.destroy()
                  --this.availableDarts;
                if (this.queuedDarts.length > 0) {
                  this.queuedDarts.pop();
                }
                this.isCanTap = true;
                this.hitDarts.push(new HitDart(Math.PI * 0.5, this.formattedDartImage, this.gameTarget));
                if (this.availableDarts <= 0) {
                  this.nextLevel();
                } else {
                  // 初始化一个待发射的飞镖
                  this.initializeHittingDart();
                }
              }
            }
          }
          this.paint();
        }
      },
      paint() {
        var lens, i;
        this.context().clearRect(0, 0, this.canvasWidth, this.canvasHeight);
        // 绘制等待中的飞镖
        this.hittingDart?.paint(this.context());
        // 绘制队列中的飞镖
        this.queuedDarts.forEach(dart => {
          dart.paint(this.context());
        })
        // 绘制击中的飞镖
        this.hitDarts.forEach(dart => {
          dart.paint(this.context());
        })
        // 绘制倒计时
        // this.drawProgress();
        this.context().draw();
        // #ifdef H5
        requestAnimationFrame(() => {
          this.update();
        });
        // #endif
        // #ifndef H5
        setTimeout(() => {
          this.update()
        }, 16)
        // #endif
      },
      nextLevel() {
        // 清除倒计时
        if (this.levelTimer) {
          clearInterval(this.levelTimer);
          this.levelTimer = null;
        }
        // 检测是否达到最大等级
        if (this.level > this.levelOptions.length) {
          return;
        }
        // 等级增加
        this.level++;
        // 暂停游戏
        this.pauseGame();
        // 分发事件
        this.$emit('level-success', this.level, this.level > this.levelOptions.length)
        if (this.level > this.levelOptions.length) {
          this.canvasVisible = false;
          this.isOver = true;
          this.isCanTap = false;
          this.levelGameOverVisible = true;
        }
      },
      levelChange(_levelOption) {
        // 清除倒计时
        if (this.levelTimer) {
          clearInterval(this.levelTimer);
          this.levelTimer = null;
        }
        // 还原数据
        this.queuedDarts = [];
        this.hitDarts = [];
        // 等级索引
        const levelIndex = Math.min(this.level - 1, this.levelOptions.length - 1);
        // 当前等级选项
        const levelOption = {
          ...this.levelOptions[levelIndex],
          ..._levelOption
        };
        // 关卡背景图
        this.levelBackground = levelOption.background;
        // 关卡启动页
        this.levelSplash = levelOption.splash;
        this.levelSplashVisible = true;
        this.canvasVisible = false;
        // 关卡倒计时
        this.levelDuration = this.levelCountdown = levelOption.countdown || 40;
        // 关卡游戏结束
        this.levelGameOver = levelOption.game_over;
        // 处理标靶
        uni.getImageInfo({
          src: levelOption.target,
          success: (res) => {
            // 初始化标靶
            const targetRadius = this.canvasWidth * 0.2;
            const targetX = this.canvasWidth / 2;
            const targetY = targetRadius + this.canvasHeight * 0.2;
            this.gameTarget = new GameTarget(targetX, targetY, targetRadius, res.path);

            // 格式化飞镖图片
            uni.getImageInfo({
              src: levelOption.dart,
              success: (res) => {
                const scale = DART_WIDTH / res.width;
                this.formattedDartImage = {
                  src: res.path,
                  width: res.width * scale,
                  height: res.height * scale
                }
                // 初始待发射中的飞镖
                this.initializeHittingDart();
                // 可用的飞镖数量
                this.availableDarts = levelOption.available_num;
                // 队列中的飞镖，有一个在待发射区
                const queuedLength = this.availableDarts - 1;
                for (let i = 0; i < queuedLength; ++i) {
                  const dartX = this.canvasWidth * 0.1;
                  const dartY = this.canvasHeight * 0.9 - DART_WIDTH * 0.75 * i;
                  const dart = new QueuedDart(dartX, dartY, this.formattedDartImage);
                  this.queuedDarts.push(dart);
                }
                // 射中的飞镖
                const hitLength = levelOption.hit_num;
                const hitRadian = Math.PI * 2 / hitLength;
                for (let i = 0; i < hitLength; ++i) {
                  this.hitDarts.push(new HitDart(hitRadian * i, this.formattedDartImage, this.gameTarget));
                }
                if (levelOption.speed) {
                  this.rotationSpeed = levelOption.speed * Math.PI / 180;
                } else {
                  this.rotationSpeed = this.defaultRotationSpeed;
                }
                setTimeout(() => {
                  this.levelSplashVisible = false;
                  this.levelSplash = ''
                  this.$nextTick(() => {
                    this.canvasVisible = true;
                    this.levelTimer = setInterval(() => {
                      --this.levelCountdown;
                      if (this.levelCountdown <= 0) {
                        this.overGame();
                      }
                    }, 1000);
                  })
                }, 3000)
              }
            })
          }
        })
      },
      checkCollision(dart) {
        const interval = (DART_WIDTH / 2) * (DART_WIDTH / 2);
        for (const _dart of this.hitDarts) {
          const tx = dart.x - _dart.x;
          const ty = dart.y - _dart.y;
          const distance = tx * tx + ty * ty;
          if (distance <= interval) {
            return true;
          }
        }
        return false;
      },
      hitDart(event) {
        event.stopPropagation();
        event.preventDefault();
        if (this.isCanTap) {
          this.isCanTap = false;
          if (this.hittingDart) {
            this.hittingDart.y -= this.bulletSpeed;
          }
        }
      },
    }
  }
</script>

<style lang="scss">
  .game-stage {
    position: relative;

    .canvas {
      background-size: cover;
      background-position: center;
      background-repeat: no-repeat;
    }

    .target {
      position: absolute;
    }

    .countdown {
      position: absolute;
      top: 60rpx;
      right: 60rpx;
      width: 100rpx;
      height: 100rpx;
      border-radius: 100%;
      display: flex;
      flex-direction: row;
      align-items: center;
      justify-content: center;
      box-sizing: border-box;

      .content {
        color: #ffffff;
        background-color: #5e5e5e;
        width: 90rpx;
        height: 90rpx;
        border-radius: 100%;
        display: flex;
        flex-direction: row;
        align-items: center;
        justify-content: center;
      }
    }

    .fullscreen {
      position: absolute;
      inset: 0;
      width: 100vw;
      height: 100vh;
    }
  }
</style>