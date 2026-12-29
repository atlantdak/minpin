<?php

declare(strict_types=1);

namespace MinPin\WordPress\Admin;

use MinPin\Core\Contracts\AdminContext;
use MinPin\WordPress\Brand\Brand;

/** The name and the pictures of the brand; its colors come as CSS (AssetEnqueuer). */
final class BrandContributor extends BaseAdminContributor
{
    public function contributeBootPayload(AdminContext $ctx): array
    {
        $brand = Brand::current();

        return ['brand' => [
            'name'      => $brand->name,
            'logo'      => $brand->logo,
            'icon'      => $brand->icon,
            'sign'      => $brand->sign(),
            'hasMascot' => $brand->hasMascot(),
        ]];
    }
}
