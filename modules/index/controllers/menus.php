<?php
/**
 * @filesource modules/index/controllers/menus.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Index\Menus;

use Gcms\Api as ApiController;

/**
 * API Authentication Controller
 *
 * Handles user authentication endpoints with production-grade security
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class Controller extends \Gcms\Controller
{
    /**
     * Get menu data
     *
     * @param Object $login
     *
     * @return array
     */
    public static function getMenus($login)
    {
        // Menu data - 2-level nested structure
        $menus = [
            'dashboard' => [
                'title' => 'Dashboard',
                'url' => '/',
                'icon' => 'icon-dashboard'
            ]
        ];

        if (!$login) {
            return array_values($menus);
        }

        // Add admin menus if user is admin
        if (ApiController::hasPermission($login, 'can_config')) {
            $submenus = [
                [
                    'title' => 'General Settings',
                    'url' => '/general-settings',
                    'icon' => 'icon-cog'
                ],
                [
                    'title' => 'Organization Settings',
                    'url' => '/company-settings',
                    'icon' => 'icon-office'
                ],
                [
                    'title' => 'Theme Settings',
                    'url' => '/theme-settings',
                    'icon' => 'icon-brush'
                ]
            ];
            if (ApiController::isNotDemoMode($login)) {
                $submenus[] = [
                    'title' => 'Email Settings',
                    'url' => '/email-settings',
                    'icon' => 'icon-email'
                ];
            }

            $submenus[] = [
                'title' => 'Cookie Policy',
                'url' => '/cookie-policy',
                'icon' => 'icon-verfied'
            ];

            $submenus[] = [
                'title' => 'Manage languages',
                'url' => '/languages',
                'icon' => 'icon-language'
            ];

            $adminMenu = ApiController::isAdmin($login);
            $adminMenu &= ApiController::isNotDemoMode($login);
            if ($adminMenu || ApiController::isSuperAdmin($login)) {
                $menus['users'] = [
                    'title' => 'Users',
                    'url' => '/users',
                    'icon' => 'icon-users'
                ];
                foreach (\Gcms\Category::items() as $type => $label) {
                    $submenus[] = [
                        'title' => $label,
                        'url' => '/categories?type='.rawurlencode($type),
                        'icon' => 'icon-tags'
                    ];
                }
                $submenus[] = [
                    'title' => 'Member status',
                    'url' => '/user-status',
                    'icon' => 'icon-star0'
                ];
            }
            // หน้าเหล่านี้เปิดและบันทึกได้เฉพาะผู้ดูแลสูงสุด (Index\Settings\Controller::SUPERADMIN_MODULES
            // · Index\Permission\Controller) — เดิมแสดงให้แอดมินทุกคน กดแล้วได้ 403
            if (ApiController::isSuperAdmin($login)) {
                $submenus[] = [
                    'title' => 'Permissions',
                    'url' => '/permission',
                    'icon' => 'icon-list'
                ];
                $submenus[] = [
                    'title' => 'API Settings',
                    'url' => '/api-settings',
                    'icon' => 'icon-host'
                ];
                $submenus[] = [
                    'title' => 'LINE Settings',
                    'url' => '/line-settings',
                    'icon' => 'icon-line'
                ];
                $submenus[] = [
                    'title' => 'Telegram Settings',
                    'url' => '/telegram-settings',
                    'icon' => 'icon-telegram'
                ];
                $submenus[] = [
                    'title' => 'SMS Settings',
                    'url' => '/sms-settings',
                    'icon' => 'icon-mobile'
                ];
                $submenus[] = [
                    'title' => 'AI Settings',
                    'url' => '/ai-settings',
                    'icon' => 'icon-support'
                ];
            }
            if (\Index\Users\Model::canManage($login)) {
                $submenus[] = [
                    'title' => 'Failed login attempts',
                    'url' => '/login-attempts',
                    'icon' => 'icon-lock'
                ];
            }
            $submenus[] = [
                'title' => 'Usage history',
                'url' => '/usage',
                'icon' => 'icon-report'
            ];
            $menus['settings'] = [
                'title' => 'Settings',
                'icon' => 'icon-settings',
                'children' => $submenus
            ];
        }

        // กลุ่มตั้งค่ามีให้ทุกคนที่เข้าระบบ โมดูลฝากเมนูจัดการของตัวเองไว้ตามสิทธิ์ของโมดูล
        // (ผู้จัดการห้องที่มีแค่ can_manage_booking ต้องเห็นเมนูห้อง — เดิม insertMenuChildren ทิ้งเงียบ ๆ)
        // โมดูลจึงต้องตรวจสิทธิ์เองก่อนเติม · ไม่มีใครเติมเลย = ตัดกลุ่มทิ้งก่อนส่งกลับ
        if (!isset($menus['settings'])) {
            $menus['settings'] = [
                'title' => 'Settings',
                'icon' => 'icon-settings',
                'children' => []
            ];
        }

        // Load module menus
        $menus = self::initModule($menus, 'initMenus', $login);

        // Let a module arrange the complete menu: initMenus runs in directory order,
        // so no module sees what the others add
        $menus = self::initModule($menus, 'arrangeMenus', $login);

        if (empty($menus['settings']['children'])) {
            unset($menus['settings']);
        }

        // return menus
        return array_values($menus);
    }
}
