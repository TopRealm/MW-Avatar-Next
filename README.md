# MW-Avatar-Next

MW-Avatar-Next 是基于 [MW-Avatar](https://github.com/nbdd0121/MW-Avatar) 开发的 MediaWiki 扩展，支持上传、裁剪、查看和管理用户头像。上传页和查看页使用 MediaWiki 自带的 Vue 3 和 Codex。

**已安装 Avatar？** 请先阅读[迁移指南](./MIGRATION.md)，不要同时加载两个扩展。

## 安装

需要 **MediaWiki 1.43.0 或更高版本**。PHP 版本须满足 MediaWiki 的要求，并启用 GD 扩展。本地存储无需额外安装 Composer 依赖。

在 MediaWiki 根目录执行：

```powershell
git clone https://github.com/TopRealm/MW-Avatar-Next.git extensions\MW-Avatar-Next
```

在 `LocalSettings.php` 中加载扩展：

```php
wfLoadExtension( 'MW-Avatar-Next' );
```

确认 PHP 进程可写入头像目录，并在 `Special:Version` 中检查扩展是否已加载。

## 使用

- **上传：** 默认情况下，注册用户可在偏好设置或 `Special:UploadAvatar` 中裁剪并上传自己的头像（`avatarupload`）。
- **管理：** 在 `Special:ViewAvatar` 中按用户名查询头像。管理员默认拥有删除权限（`avataradmin`），操作记录见 `Special:Log/avatar`。
- **嵌入：** 在维基文本中使用 `{{#Avatar:Example|64|64}}`。后两个参数分别指定显示宽度和高度，单位为像素。
- **链接：** 在 `$wgScriptPath` 后附加 `/extensions/MW-Avatar-Next/avatar.php?user=Example&res=64`。用户名须进行 URL 编码；`res=original` 请求原图。

## 配置

在 `LocalSettings.php` 中按需设置。完整默认值见 [extension.json](./extension.json)。

| 配置项 | 默认值 | 用途 |
| --- | --- | --- |
| `$wgDefaultAvatar` | Gravatar | 无头像时使用的图片 URL，建议改用站内图片或 HTTPS 地址 |
| `$wgMaxAvatarResolution` | `256` | 上传头像的最大边长（像素） |
| `$wgAllowedAvatarRes` | `[64, 128]` | 可按需生成的缩略图尺寸，按升序排列 |
| `$wgDefaultAvatarRes` | `128` | 未指定 `res` 时使用的尺寸 |
| `$wgAvatarUploadDirectory` | `$wgUploadDirectory/avatars` | 本地存储目录 |
| `$wgAvatarUploadPath` | `$wgUploadPath/avatars` | 对应的 URL 路径 |
| `$wgAvatarServingMethod` | `redirect` | 本地分发方式，也可选 `readfile`、`accel` 或 `sendfile` |
| `$wgVersionAvatar` | `false` | 本地重定向时用文件修改时间生成 `ver` 参数 |
| `$wgAvatarLogInRC` | `true` | 在最近更改中显示头像日志 |

以下选项默认关闭，设为 `true` 即可启用：`$wgMenuOption`（用户名建议）、`$wgUserLinkAvatar`（用户链接前的头像）、`$wgShowAvatar`（导航栏头像）和 `$wgUserPageTitleAvatar`（用户页及用户讨论页的标题头像）。显示效果取决于皮肤。

## 对象存储（可选）

1. 将 `extensions/MW-Avatar-Next/composer.json` 加入 MediaWiki 根目录下 `composer.local.json` 的 `extra.merge-plugin.include` 数组，按站点的 Composer 部署流程安装 AWS SDK。
2. 设置 `$wgAvatarS3URL`（公开访问地址）、`$wgAvatarS3Path`（对象前缀）和 `$wgAvatarS3Config`（含 `region`、`endpoint`、`bucket` 及 `credentials` 下的 `key`、`secret`）。从环境变量或站点私有配置读取凭据，不要提交到仓库。
3. 上传时扩展会为对象设置 `public-read`。仅在允许公开访问头像且存储服务支持该设置时使用。先复制并验证已有头像，再将 `$wgAvatarEnableS3` 设为 `true`。

小工具建议请求 `avatar.php?user=Example`，省略 `res` 使用站点默认尺寸。S3 上传时会预生成默认尺寸和 `$wgAllowedAvatarRes` 中的缩略图。已有头像无需重新上传：请求的缩略图不存在（404）时，扩展会从原图补生成；若补生成失败则回退到可用的原图。其他存储错误不会触发覆盖写入。

如需刷新阿里云 ESA 缓存，请启用 PHP cURL，配置见 [EsaPurge.php](./includes/EsaPurge.php)。

## 维护与测试

维护者若有必要，可以在 `ajdgg/main` 分支上合并更新，而非从原版仓库同步。首次配置可运行 `git remote add ajdgg (gh api repositories/960451347 --jq .clone_url)`（PowerShell）。不要逐个重放提交或强制推送 `master`。提交 PR 时指定 `--repo TopRealm/MW-Avatar-Next`。

在启用 GD 的 PHP CLI 中运行 `php tests/s3-avatar.php`，使用内存模拟的 S3 测试上传、缩略图补生成和失败回退，无需访问真实存储。

在扩展目录中使用 Node.js 18 或更高版本运行只读检查。测试站须允许匿名读取，URL 指向 `index.php` 所在目录。合并前分别验证 MediaWiki 1.43 和 1.47。

```powershell
$env:MW_AVATAR_TEST_URL = 'http://localhost/w'
node --test tests\compatibility.test.js
```
