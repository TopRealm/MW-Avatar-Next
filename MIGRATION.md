# 从 MW-Avatar 迁移到 MW-Avatar-Next

本文以 [nbdd0121/MW-Avatar 1.2.0（e7974e8）](https://github.com/nbdd0121/MW-Avatar/tree/e7974e88b619c0c73a627dc40c1a28539cb72299) 为基准。两个仓库独立编号，请根据仓库地址、提交和[扩展清单](./extension.json) 确认版本，不要按版本号大小判断新旧。

**同一站点继续使用本地存储时，只要用户 ID、头像目录及其 URL 映射不变，就能直接复用原图和缩略图。** 不需要重新上传图片，也不需要为本扩展单独迁移数据库表。更换扩展不等于迁移存储；请先完成本地迁移，再考虑 S3/OSS。

## 1. 确认哪些地方需要改

| 项目 | 原版 Avatar | MW-Avatar-Next |
| --- | --- | --- |
| 安装目录及加载名 | `extensions/Avatar`、`Avatar` | `extensions/MW-Avatar-Next`、`MW-Avatar-Next` |
| 运行环境 | 清单未声明最低核心版本 | MediaWiki ≥ 1.43.0，PHP 版本须满足核心要求，并启用 GD |
| 本地存储 | `<头像目录>/<用户 ID>/original.png` 和 `<尺寸>.png` | 布局及原有 10 项配置的默认值不变 |
| 权限及日志 | `avatarupload`、`avataradmin`、`avatar` 日志 | 名称和默认授权不变，可继续查看历史日志 |
| 特殊页 | `Special:UploadAvatar`、`Special:ViewAvatar` | 页面名和本地化别名不变，交互改用 Vue 3 和 Codex |
| PHP 调用 | `Avatar\Avatars` | `MWAvatarNext\Avatars`；部分方法的返回值有变化 |
| 前端及消息 | `ext.avatar.upload`、`avatar_desc` | `ext.mwAvatarNext.upload`、`mw-avatar-next-desc`，新增 `ext.mwAvatarNext.view` |
| 皮肤与小工具 | `BaseTemplateToolbox`、`SidebarBeforeOutput` 和手动安装的示例小工具 | 保留侧边栏钩子，移除 `BaseTemplateToolbox`，新增可选展示模块和 `#Avatar` 解析器函数 |

## 2. 备份并在测试站演练

1. 记录旧仓库地址、提交、站点补丁、核心版本及部署方式。备份 `LocalSettings.php`、相关配置、数据库、头像目录和 Web 服务器规则，确认备份可以还原。若还需升级 MediaWiki，请单独制订核心升级及回滚方案。
2. 核对 `$wgAvatarUploadDirectory`（磁盘目录）和 `$wgAvatarUploadPath`（URL 路径）。未显式设置时，两者分别取 `$wgUploadDirectory/avatars` 和 `$wgUploadPath/avatars`。若头像存放在旧扩展目录内，先复制到独立的持久化目录，并调整映射。
3. 用数据库和头像文件的**独立副本**搭建测试站，不要挂载生产头像目录。抽查用户的数字 ID 与 `original.png` 是否对应。跨站导入时，即使用户名相同，用户 ID 也可能不同。确认 PHP 进程可读写头像目录，不要在用户头像子目录中存放其他文件。
4. 分别记录有头像和无头像账号的访问结果。另建测试账号验证上传和删除。[本地上传逻辑](./SpecialUpload.php)会先清理该用户的旧文件，再写入新图，切勿用真实用户试传。

## 3. 部署新版代码

以下两种方式任选其一。先在测试站确认目标提交的 `extension.json` 中 `name` 为 `MW-Avatar-Next`，再将**同一提交**部署到生产环境。仅把旧目录改名不会更新代码。

### 独立安装

按 [README 的安装步骤](./README.md#安装) 将新代码放入独立目录，暂不加载。不要把新文件覆盖到旧目录。保留旧版代码用于回滚，但不要让旧版 PHP 入口继续对外提供服务。

### 使用 Git 子模块

在管理子模块的父仓库中操作。以下示例假设子模块位于父仓库根目录的 `Avatar`；若父仓库是 MediaWiki 根目录，请为两个目录加上 `extensions\` 前缀。先确认父仓库和子模块均无未提交的更改，并将 `$revision` 设为已验证的新仓库提交哈希。任一步骤失败时，请停止操作并检查原因。

```powershell
git submodule update --init -- Avatar
git mv Avatar MW-Avatar-Next
git submodule set-url MW-Avatar-Next https://github.com/TopRealm/MW-Avatar-Next.git
git -C MW-Avatar-Next fetch origin
git -C MW-Avatar-Next switch --detach $revision
git add .gitmodules MW-Avatar-Next
git diff --cached --submodule
```

检查 `.gitmodules` 的 `path`、`url` 及父仓库记录的新提交。子模块的逻辑名称可以保留 `Avatar`，不必手动修改 `.git/modules`。将路径、提交指针和站点配置一并发布。建议在全新的部署目录中检出父仓库并执行 `git submodule update --init --recursive`，避免保留旧入口。

## 4. 切换配置和引用

在维护窗口暂停头像上传和删除，完成最后一次备份。`$wgUseAvatar` 虽然仍在清单中，但代码未将其用作写入开关。请在站点或代理层暂停写入，确保所有节点同时切换。

将 `LocalSettings.php` 中的 `wfLoadExtension( 'Avatar' );` **替换为**：

```php
wfLoadExtension( 'MW-Avatar-Next' );
```

不要同时加载两个扩展。保留原有路径、尺寸、分发方式、权限和日志配置。首次切换保持 `$wgAvatarEnableS3 = false;`，无需引入 AWS SDK。检查自动加载脚本和 `composer.local.json` 中是否还引用旧目录。

### 头像链接

检查皮肤、其他扩展、站点脚本、`MediaWiki:Common.js`、小工具、反向代理及 CDN 规则。以 `$wgScriptPath` 为 `/w` 的站点为例：

```text
旧：/w/extensions/Avatar/avatar.php?user=Example&res=64
新：/w/extensions/MW-Avatar-Next/avatar.php?user=Example&res=64
```

- 保留 `user`、`res`、`ver` 和 `nocache`，对用户名进行 URL 编码。早于 1.0 的 `?Example/64` 须先转换为 `?user=Example&res=64`，不能只替换路径。
- 若仍有外部旧链接，可在 Web 服务器上仅对旧入口设置临时 302 重定向，保留查询字符串。以下 Nginx 示例适用于上述 `/w` 路径；根目录安装时去掉两处 `/w`。

```nginx
location = /w/extensions/Avatar/avatar.php {
    return 302 /w/extensions/MW-Avatar-Next/avatar.php$is_args$args;
}
```

- 确认新入口能执行 PHP，并沿用站点原有的访问控制。不要为此开放整个扩展目录。清理旧页面、脚本及头像重定向缓存，确认 CDN 能区分不同用户和尺寸。

### 自定义集成

- **PHP：** 更新命名空间、扩展注册名检查和依赖声明。生成链接可用 `MWAvatarNext\Avatars::getLinkFor( $username, 64 )`。原版 `deleteAvatar()` 返回布尔值，新版返回 `[是否成功, 消息]`，应解构后检查第一项，不能直接判断数组真假。详见 [Avatars.php](./includes/Avatars.php)。
- **表单：** 上传仍向 `Special:UploadAvatar` 提交 `avatar` 图像数据 URI，但成功后返回含 `msg` 的 JSON，不再跳转至偏好设置。删除也返回 JSON，须检查 `code` 是否为字符串 `20000`，不能只看 HTTP 状态。旧脚本若依赖 HTML 表单或选择器，需要重新适配。
- **小工具：** 已安装 `Gadget-ShowAvatar` 或 `Gadget-UserLinkAvatar` 的站点，应更新旧脚本中的入口，或停用旧脚本后再启用对应的内置选项，避免重复显示。旧皮肤若依赖 `#t-viewavatar`，请检查工具栏链接。若站点已有同名 `#Avatar` 函数，先解决冲突。

## 5. 验收与回滚

恢复写入前，在测试站完成以下检查，并在生产站复核只读项目：

- [ ] `Special:Version` 显示 MW-Avatar-Next，不再显示原版 Avatar。偏好设置、上传页和查看页可正常打开，浏览器未报告资源加载错误。可运行 [README 中的只读检查](./README.md#维护与测试)。
- [ ] 通过头像入口请求有头像的用户时，能看到原图、默认尺寸和已配置的缩略图（如 `res=64`）；请求无头像的用户时，返回默认图。检查带空格或中文的用户名、旧链接及实际图片内容，而不只检查 302 状态。
- [ ] 使用测试账号上传、裁剪并更换头像；确认普通用户不能管理他人头像，管理员可删除测试头像，删除后恢复默认图。检查 `Special:Log/avatar` 中的新旧记录。
- [ ] 若使用 `readfile`、`accel` 或 `sendfile`，确认最终响应是图片。若使用 `#Avatar`，确认浏览器能直接读取 `$wgAvatarUploadPath` 下的图片。

**回滚：** 若旧头像大量缺失、用户对应错误或写入失败，暂停写入并保存现场。恢复旧代码或父仓库提交、原加载语句和代理规则，撤销旧入口重定向并清理缓存。若切换后已有上传或删除，先核对日志和文件差异，再按需恢复受影响的文件；不要用整份旧备份覆盖新数据。复核原图和权限后再恢复服务。

## 可选：另行迁移到 S3/OSS

开启 `$wgAvatarEnableS3` **不会复制本地文件，也不会在对象缺失时自动读取本地副本**。按 [存储配置](./README.md#对象存储可选) 安装依赖后，将原图和现有缩略图复制到 `<前缀>/<用户 ID>/<文件名>`，逐项核对对象和访问 URL，再切换读写。保留本地副本；回退前先核对并同步切换后的新增、修改和删除记录。
