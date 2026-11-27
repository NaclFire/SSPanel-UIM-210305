<?php

//Thanks to http://blog.csdn.net/jollyjumper/article/details/9823047

namespace App\Controllers;

use App\Models\{
    Link,
    User,
    UserSubscribeLog
};
use App\Utils\{Subcribe, Tools};
use voku\helper\AntiXSS;
use Psr\Http\Message\ResponseInterface;

/**
 *  LinkController
 */
class LinkController extends BaseController
{
    public static $clientFlags = [
        'clash' => ['meta', 'verge', 'flclash', 'nekobox', 'clashmetaforandroid', 'stash'],
        'v2rayn' => ['general', 'v2rayn', 'v2rayng', 'passwall', 'ssrplus', 'sagernet', 'shadowrocket'],
        'quantumult' => ['quantumult%20x', 'quantumult-x'],
        'loon' => ['loon'],
        'shadowsocks' => ['shadowsocks'],
        'surge' => ['surge'],
        'singbox' => ['sing-box', 'hiddify', 'sfm'],
        'surfboard' => ['surfboard'],
    ];

    public static function GenerateRandomLink()
    {
        for ($i = 0; $i < 10; $i++) {
            $token = Tools::genRandomChar(16);
            $Elink = Link::where('token', $token)->first();
            if ($Elink == null) {
                return $token;
            }
        }

        return "couldn't alloc token";
    }

    /**
     * @param int $userid
     */
    public static function GenerateSSRSubCode(int $userid): string
    {
        $Elink = Link::where('userid', $userid)->first();
        if ($Elink != null) {
            return $Elink->token;
        }
        $NLink = new Link();
        $NLink->userid = $userid;
        $NLink->token = self::GenerateRandomLink();
        $NLink->save();

        return $NLink->token;
    }

    /**
     * @param Request $request
     * @param Response $response
     * @param array $args
     */
    public static function GetContent($request, $response, $args)
    {
        if (!$_ENV['Subscribe']) {
            return null;
        }

        $token = $args['token'];

        $Elink = Link::where('token', $token)->first();
        if ($Elink == null) {
            return null;
        }

        $user = $Elink->getUser();
        if ($user == null) {
            return null;
        }

        $opts = $request->getQueryParams();

        // 筛选节点的类型
        $Rule['type'] = ($opts['type'] ?? 'all');

        // 合并订阅以及单端口
        $Rule['is_mu'] = (int)($opts['mu'] ?? ($_ENV['mergeSub'] ?? true));

        // Emoji
        $Rule['emoji'] = $_ENV['add_emoji_to_node_name'];
        if (isset($opts['emoji'])) {
            $Rule['emoji'] = (bool)$opts['emoji'];
        }

        // 显示流量以及到期时间等
        $Rule['extend'] = $_ENV['enable_sub_extend'];
        if (isset($opts['extend'])) {
            $Rule['extend'] = (bool)$opts['extend'];
        }

        // 当前访问 URL
        $uri = $request->getUri();
        $Rule['URL'] = $_ENV['baseUrl'] . $uri->getPath()
            . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : '');

        // 订阅类型
        $subscribe_type = '';

        $sub_type_array = ['clash', 'sub', 'ssd', 'surge', 'surfboard', 'quantumult', 'quantumultx', 'list'];
        $hasSubType = false;
        foreach ($sub_type_array as $key) {
            if (!isset($opts[$key])) {
                continue;
            }
            $query_value = $opts[$key];
            if ($query_value != '0' && $query_value != '') {
                // 兼容代码开始
                if ($key == 'sub' && $query_value != 3) {
                    $query_value = 3;
                }
                // 兼容代码结束
                $SubscribeExtend = self::getSubscribeExtend($key, $query_value);
                $filename = $SubscribeExtend['filename'] . '_' . time() . '.' . $SubscribeExtend['suffix'];
                $subscribe_type = $SubscribeExtend['filename'];
                $class = ('get' . $SubscribeExtend['class']);
                $content = Subcribe::$class($user, $query_value, $opts, $Rule);
                $hasSubType = true;
                break;
            }
        }
        if (!$hasSubType) {
            $userAgent = strtolower($request->getHeader('User-Agent')[0] ?? '');
            $client = 'unknown';
            foreach (self::$clientFlags as $type => $flags) {
                foreach ($flags as $flag) {
                    if (strpos($userAgent, $flag) !== false) {
                        $client = $type;
                        break;
                    }
                }
            }
            $SubscribeExtend = self::getSubscribeExtend($client);
            $filename = $SubscribeExtend['filename'] . '_' . time() . '.' . $SubscribeExtend['suffix'];
            $subscribe_type = $SubscribeExtend['filename'];
            $class = ('get' . $SubscribeExtend['class']);
            // Lists 类需要传入具体的列表名（如 surge / quantumult / shadowrocket）
            $list = ($SubscribeExtend['class'] === 'Lists' ? $client : 0);
            $content = Subcribe::$class($user, $list, $opts, $Rule);
        }

        $getBody = self::getBody($user, $response, $content, $filename);
        // 记录订阅日志
        if ($_ENV['subscribeLog'] === true) {
            self::Subscribe_log($user, $subscribe_type, $request->getHeaderLine('User-Agent'));
        }

        return $getBody;
    }

    /**
     * 获取订阅类型的文件名
     *
     * @param string $type 订阅类型
     * @param string|null $value 值
     *
     * @return array
     */
    public static function getSubscribeExtend(string $type, $value = null): array
    {
        switch ($type) {
            case 'ss':
                $return = [
                    'filename' => 'SS',
                    'suffix' => 'txt',
                    'class' => 'Sub'
                ];
                break;
            case 'ssa':
                $return = [
                    'filename' => 'SSA',
                    'suffix' => 'json',
                    'class' => 'Lists'
                ];
                break;
            case 'ssd':
                $return = [
                    'filename' => 'SSD',
                    'suffix' => 'txt',
                    'class' => 'SSD'
                ];
                break;
            case 'ssr':
                $return = [
                    'filename' => 'SSR',
                    'suffix' => 'txt',
                    'class' => 'Sub'
                ];
                break;
            case 'sub':
                $strArray = [
                    1 => 'ssr',
                    2 => 'ss',
                    3 => 'v2rayn',
                    4 => 'trojan',
                ];
                $str = (isset($strArray[$value]) ? $strArray[$value] : $strArray[1]);
                $return = self::getSubscribeExtend($str);
                break;
            case 'clash':
                if ($value !== null) {
                    $return = self::getSubscribeExtend((int)$value == 2 ? 'clashr' : 'clash');
                } else {
                    $return = [
                        'filename' => 'Clash',
                        'suffix' => 'yaml',
                        'class' => 'Clash'
                    ];
                }
                break;
            case 'surge':
                if ($value !== null) {
                    $return = [
                        'filename' => 'Surge',
                        'suffix' => 'conf',
                        'class' => 'Surge'
                    ];
                    $return['filename'] .= $value;
                } else {
                    $return = [
                        'filename' => 'SurgeList',
                        'suffix' => 'list',
                        'class' => 'Lists'
                    ];
                }
                break;
            case 'clashr':
                $return = [
                    'filename' => 'ClashR',
                    'suffix' => 'yaml',
                    'class' => 'Clash'
                ];
                break;
            case 'v2rayn':
                $return = [
                    'filename' => 'V2RayN',
                    'suffix' => 'txt',
                    'class' => 'Sub'
                ];
                break;
            case 'kitsunebi':
                $return = [
                    'filename' => 'Kitsunebi',
                    'suffix' => 'txt',
                    'class' => 'Lists'
                ];
                break;
            case 'surfboard':
                $return = [
                    'filename' => 'Surfboard',
                    'suffix' => 'conf',
                    'class' => 'Surfboard'
                ];
                break;
            case 'quantumult':
                if ($value !== null) {
                    if ((int)$value == 2) {
                        $return = self::getSubscribeExtend('quantumult_sub');
                    } else {
                        $return = self::getSubscribeExtend('quantumult_conf');
                    }
                } else {
                    $return = [
                        'filename' => 'Quantumult',
                        'suffix' => 'conf',
                        'class' => 'Lists'
                    ];
                }
                break;
            case 'quantumultx':
                $return = [
                    'filename' => 'QuantumultX',
                    'suffix' => 'txt',
                    'class' => 'Lists'
                ];
                if ($value !== null) {
                    $return['class'] = 'QuantumultX';
                }
                break;
            case 'shadowrocket':
                $return = [
                    'filename' => 'Shadowrocket',
                    'suffix' => 'txt',
                    'class' => 'Lists'
                ];
                break;
            case 'clash_provider':
                $return = [
                    'filename' => 'ClashProvider',
                    'suffix' => 'yaml',
                    'class' => 'Lists'
                ];
                break;
            case 'clashr_provider':
                $return = [
                    'filename' => 'ClashRProvider',
                    'suffix' => 'yaml',
                    'class' => 'Lists'
                ];
                break;
            case 'quantumult_sub':
                $return = [
                    'filename' => 'QuantumultSub',
                    'suffix' => 'conf',
                    'class' => 'Quantumult'
                ];
                break;
            case 'quantumult_conf':
                $return = [
                    'filename' => 'QuantumultConf',
                    'suffix' => 'conf',
                    'class' => 'Quantumult'
                ];
                break;
            case 'list':
                // ?list=xxx 统一入口
                $list = (string)($value ?? '');
                $map = [
                    'clash' => 'clash_provider',
                    'clashr' => 'clashr_provider',
                ];
                $return = self::getSubscribeExtend($map[$list] ?? ($list !== '' ? $list : 'v2rayn'));
                break;
            default:
                $return = [
                    'filename' => 'UndefinedNode',
                    'suffix' => 'txt',
                    'class' => 'Sub'
                ];
                break;
        }
        return $return;
    }

    /**
     * 记录订阅日志
     *
     * @param User $user 用户
     * @param string $type 订阅类型
     * @param string $ua UA
     *
     * @return void
     */
    private static function Subscribe_log($user, $type, $ua)
    {
        $log = new UserSubscribeLog();
        $log->user_name = $user->user_name;
        $log->user_id = $user->id;
        $log->email = $user->email;
        $log->subscribe_type = $type;
        $log->request_ip = $_SERVER['REMOTE_ADDR'];
        $log->request_time = date('Y-m-d H:i:s');
        $antiXss = new AntiXSS();
        $log->request_user_agent = $antiXss->xss_clean($ua);
        $log->save();
    }

    /**
     * 响应内容
     *
     * @param User $user
     * @param array $response
     * @param string $content 订阅内容
     * @param string $filename 文件名
     */
    public static function getBody($user, $response, $content, $filename): ResponseInterface
    {
        $response = $response
            ->withHeader(
                'Content-type',
                ' application/octet-stream; charset=utf-8'
            )
            ->withHeader(
                'Cache-Control',
                'no-store, no-cache, must-revalidate'
            )
            ->withHeader(
                'Content-Disposition',
                ' attachment; filename=' . $filename
            )
            ->withHeader(
                'profile-update-interval',
                '24'
            )
            ->withHeader(
                'Subscription-Userinfo',
                (' upload=' . $user->u
                    . '; download=' . $user->d
                    . '; total=' . $user->transfer_enable
                    . '; expire=' . strtotime($user->class_expire))
            );

        return $response->write($content);
    }

    /**
     * 订阅链接汇总
     *
     * @param User $user 用户
     * @param int $int 当前用户访问的订阅类型
     *
     * @return array
     */
    public static function getSubinfo($user, $int = 0)
    {
        return Subcribe::getSubinfo($user, $int);
    }

    public static function getListItem($item, $list)
    {
        return Subcribe::getListItem($item, $list);
    }

    public static function getListExtend($user, $list)
    {
        return Subcribe::getListExtend($user, $list);
    }

    /**
     * 输出节点列表
     */
    public static function getLists($user, $list, $opts, $Rule)
    {
        return Subcribe::getLists($user, $list, $opts, $Rule);
    }

    /**
     * Surge 配置
     */
    public static function getSurge($user, $surge, $opts, $Rule)
    {
        return Subcribe::getSurge($user, (int)$surge, $opts, $Rule);
    }

    /**
     * Quantumult 配置
     */
    public static function getQuantumult($user, $quantumult, $opts, $Rule)
    {
        return Subcribe::getQuantumult($user, (int)$quantumult, $opts, $Rule);
    }

    /**
     * QuantumultX 配置
     */
    public static function getQuantumultX($user, $quantumultx, $opts, $Rule)
    {
        return Subcribe::getQuantumultX($user, (int)$quantumultx, $opts, $Rule);
    }

    /**
     * Surfboard 配置
     */
    public static function getSurfboard($user, $surfboard, $opts, $Rule)
    {
        return Subcribe::getSurfboard($user, (int)$surfboard, $opts, $Rule);
    }

    /**
     * SSD 订阅
     */
    public static function getSSD($user, $ssd, $opts, $Rule)
    {
        return Subcribe::getSSD($user, (int)$ssd, $opts, $Rule);
    }

    /**
     * Clash 配置
     *
     * @param User $user 用户
     * @param int $clash 订阅类型
     * @param array $opts request
     * @param array $Rule 节点筛选规则
     *
     * @return string
     */
    public static function getClash($user, $clash, $opts, $Rule)
    {
        return Subcribe::getClash($user, (int)$clash, $opts, $Rule);
    }

    /**
     * 通用订阅，ssr & v2rayn
     *
     * @param User $user 用户
     * @param int $sub 订阅类型
     * @param array $opts request
     * @param array $Rule 节点筛选规则
     *
     * @return string
     */
    public static function getSub($user, $sub, $opts, $Rule)
    {
        return Subcribe::getSub($user, (int)$sub, $opts, $Rule);
    }
}
