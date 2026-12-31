<?php

namespace App\Controllers;

use App\Models\{
    Bought,
    Coupon,
    Node,
    Shop,
    User
};
use App\Utils\{
    Tools,
    DatatablesHelper
};
use App\Services\{
    Analytics,
    Gateway\ChenPay
};
use App\Services\Config;
use Ozdemir\Datatables\Datatables;
use Illuminate\Database\Capsule\Manager as Capsule;

/**
 *  Admin Controller
 */
class AdminController extends UserController
{
    public function index($request, $response, $args)
    {
        $sts = new Analytics();
        return $this->view()->assign('sts', $sts)->display('admin/index.tpl');
    }

    public function accountStats($request, $response, $args)
    {
        $queryParams = $request->getQueryParams();
        [$startDate, $endDate, $startTime, $endTime] = $this->parseAccountStatsRange($queryParams);

        $isAdmin = $this->user->isAdmin();
        $selfId = (int)$this->user->id;

        $salesmen = [];
        $salesmanId = 0;
        $isSelf = false;
        $selectedSalesman = null;

        if (!$isAdmin) {
            // 代理只能查看自己名下的统计信息
            $salesmanId = $selfId;
            $isSelf = true;
            $selectedSalesman = $this->user;
        } else {
            $salesmanId = isset($queryParams['salesman_id']) ? (int)$queryParams['salesman_id'] : 0;
            $salesmen = User::where('is_salesman', '=', 1)->orderBy('id')->get();

            // 允许管理员查看自己账号下的统计信息，无需先将账号设为代理
            $isSelf = $selfId > 0 && $salesmanId === $selfId;
            if ($isSelf) {
                $selectedSalesman = $this->user;
            } else {
                foreach ($salesmen as $salesman) {
                    if ((int)$salesman->id === $salesmanId) {
                        $selectedSalesman = $salesman;
                        break;
                    }
                }
            }
        }

        $stats = $this->emptyAccountStatsData();
        $table_config = [];

        if ($selectedSalesman != null) {
            $stats = $this->buildAccountStatsData($salesmanId, $startTime, $endTime);

            $table_config['total_column'] = [
                'datetime' => '购买时间',
                'type' => '类型',
                'user_id' => '用户ID',
                'user_name' => '用户名',
                'email' => '邮箱',
                'shop_name' => '套餐',
                'price' => '订单金额',
            ];
            if ($isSelf) {
                $table_config['total_column']['paid'] = '实付金额';
            } else {
                $table_config['total_column']['salesman_price'] = '代理支付';
            }
            $table_config['total_column']['source'] = '来源';

            $table_config['default_show_column'] = [
                'datetime', 'type', 'user_id', 'user_name', 'shop_name', 'price', 'source'
            ];

            $ajaxParams = $salesmanId > 0 ? ['salesman_id' => $salesmanId] : [];
            if ($startDate !== '') {
                $ajaxParams['start_date'] = $startDate;
            }
            if ($endDate !== '') {
                $ajaxParams['end_date'] = $endDate;
            }
            $table_config['ajax_url'] = '/admin/account_stats/ajax?' . http_build_query($ajaxParams);
        }

        return $this->view()
            ->assign('salesmen', $salesmen)
            ->assign('salesmanId', $salesmanId)
            ->assign('isSelf', $isSelf)
            ->assign('startDate', $startDate)
            ->assign('endDate', $endDate)
            ->assign('selectedSalesman', $selectedSalesman)
            ->assign('newCount', $stats['newCount'])
            ->assign('renewCount', $stats['renewCount'])
            ->assign('totalCount', $stats['newCount'] + $stats['renewCount'])
            ->assign('orderTotal', number_format($stats['orderTotal'], 2, '.', ''))
            ->assign('paidTotal', number_format($stats['paidTotal'], 2, '.', ''))
            ->assign('discountTotal', number_format($stats['discountTotal'], 2, '.', ''))
            ->assign('salesmanBalance', $selectedSalesman != null
                ? number_format((float)$selectedSalesman->money, 2, '.', '')
                : '0.00')
            ->assign('newShopStats', $stats['newShopStats'])
            ->assign('renewShopStats', $stats['renewShopStats'])
            ->assign('table_config', $table_config)
            ->display('admin/account_stats.tpl');
    }

    public function accountStatsAjax($request, $response, $args)
    {
        $queryParams = $request->getQueryParams();
        $salesmanId = isset($queryParams['salesman_id']) ? (int)$queryParams['salesman_id'] : 0;
        if (!$this->user->isAdmin()) {
            // 代理只能查询自己名下的明细
            $salesmanId = (int)$this->user->id;
        }
        [, , $startTime, $endTime] = $this->parseAccountStatsRange($queryParams);

        $details = [];
        if ($salesmanId > 0 && $salesmanId === (int)$this->user->id) {
            // 查看自己账号的统计（管理员查看自己或代理查看自己）
            $salesman = $this->user;
        } elseif ($this->user->isAdmin()) {
            $salesman = User::where('id', '=', $salesmanId)
                ->where('is_salesman', '=', 1)
                ->first();
        } else {
            $salesman = null;
        }
        if ($salesman != null) {
            $details = $this->buildAccountStatsData($salesmanId, $startTime, $endTime)['details'];
        }

        $recordTotal = count($details);

        // 搜索
        $searchParam = $request->getParam('search');
        $search = is_array($searchParam) ? ($searchParam['value'] ?? '') : '';
        if ($search !== '') {
            $details = array_values(array_filter($details, static function ($row) use ($search) {
                $haystack = implode(' ', [
                    $row['type'],
                    $row['user_id'],
                    $row['user_name'],
                    $row['email'],
                    $row['shop_name'],
                    $row['price'],
                    $row['salesman_price'],
                    $row['source'],
                    $row['datetime'],
                ]);
                return stripos($haystack, $search) !== false;
            }));
        }
        $filteredTotal = count($details);

        // 排序
        $order = $request->getParam('order');
        $orderField = 'datetime';
        $orderDir = 'desc';
        if (is_array($order) && isset($order[0])) {
            $orderDir = strtolower($order[0]['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
            $orderColumn = (int)($order[0]['column'] ?? 0);
            $columns = $request->getParam('columns');
            if (is_array($columns) && isset($columns[$orderColumn]['data'])) {
                $orderField = $columns[$orderColumn]['data'];
            }
        }

        usort($details, static function ($a, $b) use ($orderField, $orderDir) {
            switch ($orderField) {
                case 'user_id':
                    $left = $a['user_id'];
                    $right = $b['user_id'];
                    break;
                case 'price':
                    $left = $a['price_raw'];
                    $right = $b['price_raw'];
                    break;
                case 'salesman_price':
                    $left = $a['salesman_price_raw'];
                    $right = $b['salesman_price_raw'];
                    break;
                case 'paid':
                    $left = $a['paid_raw'];
                    $right = $b['paid_raw'];
                    break;
                case 'type':
                    $left = $a['type'];
                    $right = $b['type'];
                    break;
                case 'user_name':
                    $left = $a['user_name'];
                    $right = $b['user_name'];
                    break;
                case 'email':
                    $left = $a['email'];
                    $right = $b['email'];
                    break;
                case 'shop_name':
                    $left = $a['shop_name'];
                    $right = $b['shop_name'];
                    break;
                case 'source':
                    $left = $a['source'];
                    $right = $b['source'];
                    break;
                case 'datetime':
                default:
                    $left = $a['datetime_ts'];
                    $right = $b['datetime_ts'];
                    break;
            }

            $cmp = $left <=> $right;
            return $orderDir === 'asc' ? $cmp : -$cmp;
        });

        // 分页
        $start = max(0, (int)($request->getParam('start') ?? 0));
        $length = (int)($request->getParam('length') ?? 50);
        if ($length < 0) {
            $pageData = array_slice($details, $start);
        } else {
            $pageData = array_slice($details, $start, max(1, $length));
        }

        return $response->withJson([
            'draw' => (int)($request->getParam('draw') ?? 0),
            'recordsTotal' => $recordTotal,
            'recordsFiltered' => $filteredTotal,
            'data' => $pageData,
        ]);
    }

    public function accountStatsBalance($request, $response, $args)
    {
        $salesmanId = (int)$request->getParam('salesman_id');
        $amount = $request->getParam('amount');
        if (!is_numeric($amount)) {
            return $response->withJson(['ret' => 0, 'msg' => '请输入有效的调整金额']);
        }

        $amount = round((float)$amount, 2);
        if ($amount == 0) {
            return $response->withJson(['ret' => 0, 'msg' => '调整金额不能为 0']);
        }

        $salesman = User::where('id', '=', $salesmanId)
            ->where('is_salesman', '=', 1)
            ->first();
        if ($salesman == null) {
            return $response->withJson(['ret' => 0, 'msg' => '代理账号不存在']);
        }

        $newBalance = round((float)$salesman->money + $amount, 2);
        if ($newBalance < 0) {
            return $response->withJson(['ret' => 0, 'msg' => '扣减后余额不能为负数']);
        }

        $salesman->addMoneyLog($amount);
        $salesman->money = $newBalance;
        if (!$salesman->save()) {
            return $response->withJson(['ret' => 0, 'msg' => '余额调整失败']);
        }

        return $response->withJson([
            'ret' => 1,
            'msg' => ($amount > 0 ? '充值' : '扣减') . '成功，当前余额 '
                . number_format($newBalance, 2, '.', ''),
            'balance' => number_format($newBalance, 2, '.', ''),
        ]);
    }

    private function parseAccountStatsRange(array $params): array
    {
        $startDate = isset($params['start_date']) ? trim($params['start_date']) : '';
        $endDate = isset($params['end_date']) ? trim($params['end_date']) : '';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            $startDate = '';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $endDate = '';
        }
        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }
        $startTime = $startDate !== '' ? strtotime($startDate . ' 00:00:00') : null;
        $endTime = $endDate !== '' ? strtotime($endDate . ' 23:59:59') : null;
        if ($startTime === false || ($startTime !== null && date('Y-m-d', $startTime) !== $startDate)) {
            $startDate = '';
            $startTime = null;
        }
        if ($endTime === false || ($endTime !== null && date('Y-m-d', $endTime) !== $endDate)) {
            $endDate = '';
            $endTime = null;
        }

        return [$startDate, $endDate, $startTime, $endTime];
    }

    private function emptyAccountStatsData(): array
    {
        return [
            'newCount' => 0,
            'renewCount' => 0,
            'orderTotal' => 0.0,
            'paidTotal' => 0.0,
            'discountTotal' => 0.0,
            'newShopStats' => [],
            'renewShopStats' => [],
            'details' => [],
        ];
    }

    private function buildAccountStatsData(int $salesmanId, ?int $startTime, ?int $endTime): array
    {
        $result = $this->emptyAccountStatsData();

        $buyers = User::where('ref_by', '=', $salesmanId)->get()->keyBy('id');
        $buyerIds = $buyers->keys()->all();
        if (empty($buyerIds)) {
            return $result;
        }

        // 按购买时间升序，便于将每个用户的第一笔订单判定为新开通
        $boughts = Bought::whereIn('userid', $buyerIds)
            ->orderBy('datetime', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $shops = Shop::whereIn('id', $boughts->pluck('shopid')->unique()->all())
            ->get()
            ->keyBy('id');

        $firstBought = [];
        foreach ($boughts as $bought) {
            // 是否首次购买按用户全部历史订单判定，不受时间范围影响
            $isNew = !isset($firstBought[$bought->userid]);
            $firstBought[$bought->userid] = true;

            $boughtTime = (int)$bought->datetime;
            if (($startTime !== null && $boughtTime < $startTime)
                || ($endTime !== null && $boughtTime > $endTime)) {
                continue;
            }

            $shop = $shops->get($bought->shopid);
            $shopName = $shop != null ? $shop->name : '套餐已删除';
            $buyer = $buyers->get($bought->userid);
            $shopId = (int)$bought->shopid;
            $price = (float)$bought->price;
            // 订单金额按原价统计；实际支付按每笔实付统计（代理代开取代理实付价，用户自购取订单金额）
            $paid = $bought->salesman_price !== null ? (float)$bought->salesman_price : $price;
            $result['orderTotal'] += $price;
            $result['paidTotal'] += $paid;

            if ($isNew) {
                ++$result['newCount'];
                if (!isset($result['newShopStats'][$shopId])) {
                    $result['newShopStats'][$shopId] = ['name' => $shopName, 'count' => 0];
                }
                ++$result['newShopStats'][$shopId]['count'];
            } else {
                ++$result['renewCount'];
                if (!isset($result['renewShopStats'][$shopId])) {
                    $result['renewShopStats'][$shopId] = ['name' => $shopName, 'count' => 0];
                }
                ++$result['renewShopStats'][$shopId]['count'];
            }

            $result['details'][] = [
                'datetime' => date('Y-m-d H:i:s', $boughtTime),
                'datetime_ts' => $boughtTime,
                'type' => $isNew ? '新开通' : '续费',
                'user_id' => (int)$bought->userid,
                'user_name' => $buyer != null ? $buyer->user_name : '用户已删除',
                'email' => $buyer != null ? $buyer->email : '',
                'shop_name' => $shopName,
                'price' => number_format($price, 2, '.', ''),
                'price_raw' => $price,
                'salesman_price' => $bought->salesman_price === null
                    ? '-'
                    : number_format((float)$bought->salesman_price, 2, '.', ''),
                'salesman_price_raw' => $bought->salesman_price === null ? -1 : (float)$bought->salesman_price,
                'paid' => number_format($paid, 2, '.', ''),
                'paid_raw' => $paid,
                'source' => $bought->salesman_price === null ? '管理员代开/其他' : '代理支付',
            ];
        }

        $result['discountTotal'] = round($result['orderTotal'] - $result['paidTotal'], 2);

        $result['newShopStats'] = array_values($result['newShopStats']);
        $result['renewShopStats'] = array_values($result['renewShopStats']);
        usort($result['newShopStats'], static function ($a, $b) {
            return strcmp($a['name'], $b['name']);
        });
        usort($result['renewShopStats'], static function ($a, $b) {
            return strcmp($a['name'], $b['name']);
        });

        return $result;
    }

    public function node($request, $response, $args)
    {
        $nodes = Node::all();
        return $this->view()->assign('nodes', $nodes)->display('admin/node.tpl');
    }

    public function editConfig($request, $response, $args)
    {
        return (new ChenPay())->editConfig();
    }

    public function saveConfig($request, $response, $args)
    {
        return (new ChenPay())->saveConfig($request);
    }

    public function sys()
    {
        return $this->view()->display('admin/index.tpl');
    }

    public function invite($request, $response, $args)
    {
        $table_config['total_column'] = array(
            'id' => 'ID',
            'total' => '原始金额', 'event_user_id' => '发起用户ID',
            'event_user_name' => '发起用户名', 'ref_user_id' => '获利用户ID',
            'ref_user_name' => '获利用户名', 'ref_get' => '获利金额',
            'datetime' => '时间'
        );
        $table_config['default_show_column'] = array();
        foreach ($table_config['total_column'] as $column => $value) {
            $table_config['default_show_column'][] = $column;
        }
        $table_config['ajax_url'] = 'payback/ajax';
        return $this->view()->assign('table_config', $table_config)->display('admin/invite.tpl');
    }

    public function chgInvite($request, $response, $args)
    {
        $prefix = $request->getParam('prefix');

        if ($request->getParam('userid') != NULL && $request->getParam('refid') != NULL) {
            if (strpos($request->getParam('userid'), '@') != false) {
                $user = User::where('email', '=', $request->getParam('userid'))->first();
            } else {
                $user = User::Where('id', '=', $request->getParam('userid'))->first();
            }

            if ($user == null) {
                $res['ret'] = 0;
                $res['msg'] = '邀请者更改失败，检查用户id是否输入正确';
                return $response->getBody()->write(json_encode($res));
            }
            $uid = $user->id;
        } else {
            $uid = 0;
        }
        $user->ref_by = $request->getParam('refid');
        $user->save();
        $res['ret'] = 1;
        $res['msg'] = '邀请者更改成功';
        return $response->getBody()->write(json_encode($res));
    }

    public function addInvite($request, $response, $args)
    {
        $num = $request->getParam('num');
        $prefix = $request->getParam('prefix');

        if (Tools::isInt($num) == false) {
            $res['ret'] = 0;
            $res['msg'] = '非法请求';
            return $response->getBody()->write(json_encode($res));
        }

        if ($request->getParam('uid') != '0') {
            if (strpos($request->getParam('uid'), '@') != false) {
                $user = User::where('email', '=', $request->getParam('uid'))->first();
            } else {
                $user = User::Where('id', '=', $request->getParam('uid'))->first();
            }

            if ($user == null) {
                $res['ret'] = 0;
                $res['msg'] = '邀请次数添加失败，检查用户id或者用户邮箱是否输入正确';
                return $response->getBody()->write(json_encode($res));
            }
            $uid = $user->id;
        } else {
            $uid = 0;
        }
        $user->invite_num += $num;
        $user->save();
        $res['ret'] = 1;
        $res['msg'] = '邀请次数添加成功';
        return $response->getBody()->write(json_encode($res));
    }

    public function coupon($request, $response, $args)
    {
        $table_config['total_column'] = array(
            'id' => 'ID', 'code' => '优惠码',
            'expire' => '过期时间', 'shop' => '限定商品ID',
            'credit' => '额度', 'onetime' => '次数'
        );
        $table_config['default_show_column'] = array();
        foreach ($table_config['total_column'] as $column => $value) {
            $table_config['default_show_column'][] = $column;
        }
        $table_config['ajax_url'] = 'coupon/ajax';
        return $this->view()->assign('table_config', $table_config)->display('admin/coupon.tpl');
    }

    public function addCoupon($request, $response, $args)
    {
        $code = new Coupon();
        $code->onetime = $request->getParam('onetime');
        $generate_type = $request->getParam('generate_type');
        $final_code = $request->getParam('prefix');

        if (empty($final_code) && ($generate_type == 1 || $generate_type == 3)) {
            $res['ret'] = 0;
            $res['msg'] = '优惠码不能为空';
            return $response->getBody()->write(json_encode($res));
        }

        if ($generate_type == 1) {
            if (Coupon::where('code', $final_code)->count() != 0) {
                $res['ret'] = 0;
                $res['msg'] = '优惠码已存在';
                return $response->getBody()->write(json_encode($res));
            }
        } else {
            while (true) {
                if ($generate_type == 2) {
                    $temp_code = Tools::genRandomChar(8);
                } elseif ($generate_type == 3) {
                    $temp_code = $final_code . Tools::genRandomChar(8);
                }

                if (Coupon::where('code', $temp_code)->count() == 0) {
                    $final_code = $temp_code;
                    break;
                }
            }
        }

        $code->code = $final_code;
        $code->expire = time() + $request->getParam('expire') * 3600;
        $code->shop = $request->getParam('shop');
        $code->credit = $request->getParam('credit');

        $code->save();

        $res['ret'] = 1;
        $res['msg'] = '优惠码添加成功';
        return $response->getBody()->write(json_encode($res));
    }

    public function trafficLog($request, $response, $args)
    {
        $table_config['total_column'] = array(
            'id' => 'ID', 'user_id' => '用户ID',
            'user_name' => '用户名',
            'origin_traffic' => '实际使用流量',
            'log_time' => '记录时间'
        );
        $table_config['default_show_column'] = array(
            'id', 'user_id', 'user_name',
            'origin_traffic', 'log_time'
        );
        $table_config['ajax_url'] = 'trafficlog/ajax';
        return $this->view()->assign('table_config', $table_config)->display('admin/trafficlog.tpl');
    }

    public function trafficMinuteLog($request, $response, $args)
    {
        $table_config['total_column'] = array(
            'id' => 'ID', 'user_id' => '用户ID',
            'user_name' => '用户名', 'node_name' => '使用节点',
            'origin_traffic' => '实际使用流量',
            'log_time' => '记录时间'
        );
        $table_config['default_show_column'] = array(
            'id', 'user_id', 'user_name', 'node_name',
            'origin_traffic', 'log_time'
        );
        $table_config['ajax_url'] = 'trafficminutelog/ajax';
        return $this->view()->assign('table_config', $table_config)->display('admin/trafficminutelog.tpl');
    }

    public function ajax_trafficMinuteLog($request, $response, $args)
    {
        $draw = max(0, (int) $request->getParam('draw', 0));
        $start = max(0, (int) $request->getParam('start', 0));
        $length = (int) $request->getParam('length', 10);
        $length = $length < 1 ? 10 : min($length, 100);

        $capsule = new Capsule();
        $capsule->addConnection(Config::getDbConfig(), 'default');
        $db = $capsule->getConnection('default');

        $isAdmin = $this->user->isAdmin();
        $searchUser = trim((string) $request->getParam('user', ''));
        $searchNode = trim((string) $request->getParam('node', ''));
        $startTime = trim((string) $request->getParam('startTime', ''));
        $startTimestamp = $startTime !== '' ? strtotime($startTime) : false;
        $endTime = trim((string) $request->getParam('endTime', ''));
        $endTimestamp = $endTime !== '' ? strtotime($endTime) : false;
        if ($endTimestamp !== false && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endTime)) {
            // 仅选择日期时包含当天整天
            $endTimestamp = strtotime($endTime . ' 23:59:59');
        }

        // 节点名过滤先在 ss_node（小表）里解析成节点 ID。
        // 否则 user_traffic_log（每分钟日志，数据量极大）要和 ss_node 做 join，
        // 再对 node.name 做无法走索引的 LIKE '%...%'，会退化成全表扫描而超时。
        $nodeIds = null;
        if ($searchNode !== '') {
            $nodeIds = [];
            $nodeRows = $db->table('ss_node')
                ->select('id')
                ->where('name', 'like', '%' . $searchNode . '%')
                ->get();
            foreach ($nodeRows as $nodeRow) {
                $nodeIds[] = (int) $nodeRow->id;
            }
            if (empty($nodeIds)) {
                // 没有匹配的节点，结果必然为空，直接返回，避免扫描分钟日志表。
                $body = $response->getBody();
                $body->write(json_encode([
                    'draw' => $draw,
                    'recordsTotal' => 0,
                    'recordsFiltered' => 0,
                    'data' => [],
                ]));
                return;
            }
        }

        // 分钟日志表数据量很大：计数只查日志表，并且只统计一次。
        // 原来会对 log + user + ss_node 关联后统计两次，大表上非常慢。
        $countQuery = $db->table('user_traffic_log as log')
            ->where('log.type', '=', 0);
        if (!$isAdmin) {
            $countQuery->join('user', 'log.user_id', '=', 'user.id')
                ->where('user.ref_by', '=', (int) $this->user->id);
        }
        if ($nodeIds !== null) {
            // 用 node_id 等值过滤，可命中 (type, node_id, id) 索引，无需 join ss_node。
            $countQuery->whereIn('log.node_id', $nodeIds);
        }
        if ($searchUser !== '') {
            $countQuery->where('log.user_id', '=', ctype_digit($searchUser) ? (int) $searchUser : -1);
        }
        if ($startTimestamp !== false) {
            $countQuery->where('log.log_time', '>=', $startTimestamp);
        }
        if ($endTimestamp !== false) {
            $countQuery->where('log.log_time', '<=', $endTimestamp);
        }
        // 页面关闭了 DataTables 自带的过滤，recordsTotal 与 recordsFiltered 使用同一个统计值
        $recordsTotal = (int) $countQuery->count();
        $recordsFiltered = $recordsTotal;

        $filteredQuery = $db->table('user_traffic_log as log')
            ->join('user', 'log.user_id', '=', 'user.id')
            ->join('ss_node as node', 'log.node_id', '=', 'node.id')
            ->where('log.type', '=', 0);
        if (!$isAdmin) {
            $filteredQuery->where('user.ref_by', '=', (int) $this->user->id);
        }
        if ($searchUser !== '') {
            $filteredQuery->where('log.user_id', '=', ctype_digit($searchUser) ? (int) $searchUser : -1);
        }
        if ($nodeIds !== null) {
            $filteredQuery->whereIn('log.node_id', $nodeIds);
        }
        if ($startTimestamp !== false) {
            $filteredQuery->where('log.log_time', '>=', $startTimestamp);
        }
        if ($endTimestamp !== false) {
            $filteredQuery->where('log.log_time', '<=', $endTimestamp);
        }
        $columns = ['log.id', 'log.user_id', 'user.user_name', 'node.name', 'log.traffic', 'log.log_time'];
        $orders = (array) $request->getParam('order', []);
        $order = isset($orders[0]) && is_array($orders[0]) ? $orders[0] : [];
        $orderIndex = isset($order['column']) ? (int) $order['column'] : 0;
        $orderColumn = isset($columns[$orderIndex]) ? $columns[$orderIndex] : 'log.id';
        $orderDirection = isset($order['dir']) && strtolower($order['dir']) === 'asc' ? 'asc' : 'desc';
        $rows = $filteredQuery
            ->select('log.id', 'log.user_id', 'user.user_name', 'node.name as node_name', 'log.traffic as origin_traffic', 'log.log_time')
            ->orderBy($orderColumn, $orderDirection)
            ->orderBy('log.id', 'desc')
            ->offset($start)
            ->limit($length)
            ->get();

        $data = [];
        foreach ($rows as $row) {
            $data[] = [
                'id' => $row->id,
                'user_id' => $row->user_id,
                'user_name' => $row->user_name,
                'node_name' => $row->node_name,
                'origin_traffic' => $row->origin_traffic,
                'log_time' => date('Y-m-d H:i:s', $row->log_time),
            ];
        }
        $body = $response->getBody();
        $body->write(json_encode([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ]));
    }

    public function ajax_trafficLog($request, $response, $args)
    {
        $isAdmin = $this->user->isAdmin();
        $draw = max(0, (int) $request->getParam('draw', 0));
        $start = max(0, (int) $request->getParam('start', 0));
        $length = (int) $request->getParam('length', 10);
        // DataTables uses -1 for "all rows"; do not allow that to load the full log table.
        $length = $length < 1 ? 10 : min($length, 100);

        $capsule = new Capsule();
        $capsule->addConnection(Config::getDbConfig(), 'default');
        $db = $capsule->getConnection('default');
        $baseQuery = $db->table('user_traffic_log as log')
            ->join('user', 'log.user_id', '=', 'user.id')
            ->where('log.type', '=', 1);

        if (!$isAdmin) {
            $baseQuery->where('user.ref_by', '=', (int) $this->user->id);
        }

        $recordsTotal = (clone $baseQuery)->count();
        $columns = [
            'log.id', 'log.user_id', 'user.user_name', 'log.traffic', 'log.log_time'
        ];
        $filteredQuery = clone $baseQuery;
        $hasFilter = false;

        $searchUser = trim((string) $request->getParam('user', ''));
        if ($searchUser !== '') {
            $filteredQuery->where('log.user_id', '=', ctype_digit($searchUser) ? (int) $searchUser : -1);
            $hasFilter = true;
        }

        $searchParam = $request->getParam('search', []);
        $search = trim((string) (is_array($searchParam) ? ($searchParam['value'] ?? '') : ''));
        if ($search !== '') {
            $filteredQuery->where(function ($query) use ($columns, $search) {
                foreach ($columns as $column) {
                    $query->orWhere($column, 'like', '%' . $search . '%');
                }
            });
            $hasFilter = true;
        }

        $startTime = trim((string) $request->getParam('startTime', ''));
        $startTimestamp = $startTime !== '' ? strtotime($startTime) : false;
        if ($startTimestamp !== false) {
            $filteredQuery->where('log.log_time', '>=', $startTimestamp);
            $hasFilter = true;
        }
        $endTime = trim((string) $request->getParam('endTime', ''));
        $endTimestamp = $endTime !== '' ? strtotime($endTime) : false;
        if ($endTimestamp !== false) {
            // 仅选择日期时包含当天整天
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $endTime)) {
                $endTimestamp = strtotime($endTime . ' 23:59:59');
            }
            $filteredQuery->where('log.log_time', '<=', $endTimestamp);
            $hasFilter = true;
        }
        $recordsFiltered = $hasFilter ? (clone $filteredQuery)->count() : $recordsTotal;
        $orders = (array) $request->getParam('order', []);
        $order = isset($orders[0]) ? $orders[0] : [];
        $orderIndex = isset($order['column']) ? (int) $order['column'] : 0;
        $orderColumn = isset($columns[$orderIndex]) ? $columns[$orderIndex] : 'log.id';
        $orderDirection = isset($order['dir']) && strtolower($order['dir']) === 'asc' ? 'asc' : 'desc';
        $rows = $filteredQuery
            ->select('log.id', 'log.user_id', 'user.user_name', 'log.traffic as origin_traffic', 'log.log_time')
            ->orderBy($orderColumn, $orderDirection)
            ->orderBy('log.id', 'desc')
            ->offset($start)
            ->limit($length)
            ->get();

        $data = [];
        foreach ($rows as $row) {
            $data[] = [
                'id' => $row->id,
                'user_id' => $row->user_id,
                'user_name' => $row->user_name,
                'origin_traffic' => $row->origin_traffic,
                'log_time' => date('Y-m-d H:i:s', $row->log_time),
            ];
        }

        $body = $response->getBody();
        $body->write(json_encode([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ]));
    }

    public function ajax_payback($request, $response, $args)
    {
        $datatables = new Datatables(new DatatablesHelper());
        $datatables->query('Select payback.id,payback.total,payback.userid as event_user_id,event_user.user_name as event_user_name,payback.ref_by as ref_user_id,ref_user.user_name as ref_user_name,payback.ref_get,payback.datetime from payback,user as event_user,user as ref_user where event_user.id = payback.userid and ref_user.id = payback.ref_by');

        $datatables->edit('datetime', static function ($data) {
            return date('Y-m-d H:i:s', $data['datetime']);
        });

        $body = $response->getBody();
        $body->write($datatables->generate());
    }

    public function ajax_coupon($request, $response, $args)
    {
        $datatables = new Datatables(new DatatablesHelper());
        $datatables->query('Select id,code,expire,shop,credit,onetime from coupon');

        $datatables->edit('expire', static function ($data) {
            return date('Y-m-d H:i:s', $data['expire']);
        });

        $body = $response->getBody();
        $body->write($datatables->generate());
    }
}
