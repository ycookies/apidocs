# dcat-plus/apidocs

基于 Laravel 8 的轻量 API 文档生成包（兼容 PHP 7.4）。

当前版本重点：**基于控制器注释提取文档，输出 OpenAPI 3.0.3 JSON**。

## 支持的注释标签

- `@group 体测-区域`
- `@authenticated` / `@unauthenticated`
- `@deprecated`
- `@queryParam page int required 页码 example:1`
- `@urlParam id int required 主键ID`
- `@header Authorization string required Bearer Token`
- `@bodyParam year int required 年份 example:2025`
- `@response 200 {"code":0,"message":"ok"}`

## DcatPlus Attributes

支持从以下 PHP Attributes 提取文档信息（无需额外迁移注释）：

- `#[\DcatPlus\Apidocs\Attributes\Group(...)]`（类/方法分组，方法优先）
- `#[\DcatPlus\Apidocs\Attributes\QueryParameter(...)]`
- `#[\DcatPlus\Apidocs\Attributes\BodyParameter(...)]`
- `#[\DcatPlus\Apidocs\Attributes\PathParameter(...)]`
- `#[\DcatPlus\Apidocs\Attributes\HeaderParameter(...)]`

说明：同名参数下，显式注释（DocBlock）优先，Attributes 次之，`validate` 推断最后兜底。

注意：Attributes 解析依赖 PHP 8+ 的反射能力；在 PHP 7.4 运行时会自动忽略 Attributes，仅保留注释与 validate 推断。

认证推断规则：

- 默认自动标记为 Bearer 认证，并补 `401 Unauthorized` 响应（可通过 `auth.default_authenticated` 配置关闭）。
- 路由包含 `auth`/`auth:*` 中间件时，也会自动标记为 Bearer 认证。
- `@authenticated`：强制标记为需要认证。
- `@unauthenticated`：强制标记为不需要认证（`security: []`），用于覆盖中间件推断。

## 用法

1. 发布配置

```bash
php artisan vendor:publish --tag=apidocs-config
```

2. 生成 JSON 文件

```bash
php artisan apidocs:generate
```

3. 在线查看

- UI: `/docs/apidocs`
- JSON: `/docs/apidocs.json`

## 注释示例

```php
/**
 * 查询学生体测统计
 * 返回区域体测汇总数据。
 *
 * @group 体测-区域
 * @authenticated
 * @queryParam page int optional 页码 example:1
 * @queryParam page_size int optional 每页条数 example:20
 * @urlParam region_id int required 区域ID
 * @bodyParam year int required 年份 example:2025
 * @response 200 {"code":0,"message":"ok","data":[]}
 */
public function index(Request $request, $region_id)
{
    // ...
}
```

## 访问控制

- `local` 环境默认允许访问。
- 非 `local` 环境默认走 `Gate::allows('viewApiDocs')`。

## 扫描范围

优先使用核心配置：

- `api_path`：按路由前缀筛选（默认 `api`）
- `api_domain`：按域名筛选（可选）

兼容配置：

- `scan.prefixes` 仍可用，仅在 `api_path` 为空时作为兜底。
