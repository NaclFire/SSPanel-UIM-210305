<?php

namespace App\Controllers\Admin;

use App\Controllers\AdminController;
use App\Models\UserSubscribeLog;
use App\Utils\QQWry;
use Psr\Http\Message\ResponseInterface;

class SubscribeLogController extends AdminController
{
    /**
     * @param Request   $request
     * @param Response  $response
     * @param array     $args
     */
    public function index($request, $response, $args): ResponseInterface
    {
        return $response->write(
            $this->view()
                ->display('admin/subscribe.tpl')
        );
    }

    /**
     * 按用户汇总指定时间范围内的订阅次数
     *
     * @param Request   $request
     * @param Response  $response
     * @param array     $args
     */
    public function ajax_summary($request, $response, $args): ResponseInterface
    {
        [$startDate, $endDate] = $this->parseDateRange($request);

        $baseQuery = UserSubscribeLog::query();
        $this->applyDateRange($baseQuery, $startDate, $endDate);

        $recordsTotal = (clone $baseQuery)->distinct()->count('user_id');

        $filteredQuery = clone $baseQuery;
        $search = $this->getSearchValue($request);
        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $filteredQuery->where(static function ($query) use ($like) {
                $query->where('user_id', 'like', $like)
                    ->orWhere('user_name', 'like', $like)
                    ->orWhere('email', 'like', $like);
            });
        }

        $recordsFiltered = (clone $filteredQuery)->distinct()->count('user_id');

        $query = $filteredQuery
            ->selectRaw('user_id, MAX(user_name) AS user_name, MAX(email) AS email, COUNT(*) AS subscribe_count')
            ->groupBy('user_id');

        [$orderField, $orderDir] = $this->getOrder($request, [
            'user_id' => 'user_id',
            'user_name' => 'user_name',
            'email' => 'email',
            'count' => 'subscribe_count',
        ], 'user_id', 'desc');

        $query->orderBy($orderField, $orderDir);

        $this->applyPagination($request, $query);

        $data = [];
        foreach ($query->get() as $row) {
            $data[] = [
                'user_id' => (int) $row->user_id,
                'user_name' => $row->user_name,
                'email' => $row->email,
                'count' => (int) $row->subscribe_count,
            ];
        }

        return $response->withJson([
            'draw' => (int) $request->getParam('draw', 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ]);
    }

    /**
     * 指定用户在指定时间范围内的全部订阅记录
     *
     * @param Request   $request
     * @param Response  $response
     * @param array     $args
     */
    public function ajax_detail($request, $response, $args): ResponseInterface
    {
        [$startDate, $endDate] = $this->parseDateRange($request);

        $userId = (int) $request->getParam('user_id', 0);
        $baseQuery = UserSubscribeLog::query()->where('user_id', $userId);
        $this->applyDateRange($baseQuery, $startDate, $endDate);

        $recordsTotal = (clone $baseQuery)->count();

        $filteredQuery = clone $baseQuery;
        $search = $this->getSearchValue($request);
        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $filteredQuery->where(static function ($query) use ($like) {
                $query->where('id', 'like', $like)
                    ->orWhere('user_name', 'like', $like)
                    ->orWhere('user_id', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('subscribe_type', 'like', $like)
                    ->orWhere('request_ip', 'like', $like)
                    ->orWhere('request_time', 'like', $like)
                    ->orWhere('request_user_agent', 'like', $like);
            });
        }

        $recordsFiltered = (clone $filteredQuery)->count();

        [$orderField, $orderDir] = $this->getOrder($request, [
            'id' => 'id',
            'user_name' => 'user_name',
            'user_id' => 'user_id',
            'email' => 'email',
            'subscribe_type' => 'subscribe_type',
            'request_ip' => 'request_ip',
            'location' => 'request_ip',
            'request_time' => 'request_time',
            'request_user_agent' => 'request_user_agent',
        ], 'id', 'desc');

        $filteredQuery->orderBy($orderField, $orderDir);
        $this->applyPagination($request, $filteredQuery);

        $iplocation = new QQWry();
        $data = [];
        foreach ($filteredQuery->get() as $row) {
            $location = $iplocation->getlocation($row->request_ip);
            $data[] = [
                'id' => (int) $row->id,
                'user_name' => $row->user_name,
                'user_id' => (int) $row->user_id,
                'email' => $row->email,
                'subscribe_type' => $row->subscribe_type,
                'request_ip' => $row->request_ip,
                'location' => iconv('gbk', 'utf-8//IGNORE', $location['country'] . $location['area']),
                'request_time' => $row->request_time,
                'request_user_agent' => $row->request_user_agent,
            ];
        }

        return $response->withJson([
            'draw' => (int) $request->getParam('draw', 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ]);
    }

    private function parseDateRange($request): array
    {
        $startDate = $this->normalizeDate($request->getParam('start_date', ''));
        $endDate = $this->normalizeDate($request->getParam('end_date', ''));

        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        return [$startDate, $endDate];
    }

    private function normalizeDate($value): string
    {
        $value = trim((string) $value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }

        $timestamp = strtotime($value);
        if ($timestamp === false || date('Y-m-d', $timestamp) !== $value) {
            return '';
        }

        return $value;
    }

    private function applyDateRange($query, string $startDate, string $endDate)
    {
        if ($startDate !== '') {
            $query->where('request_time', '>=', $startDate . ' 00:00:00');
        }
        if ($endDate !== '') {
            $query->where('request_time', '<=', $endDate . ' 23:59:59');
        }

        return $query;
    }

    private function getSearchValue($request): string
    {
        $search = $request->getParam('search');

        return is_array($search) ? trim((string) ($search['value'] ?? '')) : '';
    }

    private function getOrder($request, array $fieldMap, string $defaultField, string $defaultDir): array
    {
        $orderField = $defaultField;
        $orderDir = $defaultDir;

        $order = $request->getParam('order');
        if (is_array($order) && isset($order[0])) {
            $orderDir = strtolower($order[0]['dir'] ?? $defaultDir) === 'asc' ? 'asc' : 'desc';
            $orderColumn = (int) ($order[0]['column'] ?? 0);
            $columns = $request->getParam('columns');
            if (is_array($columns) && isset($columns[$orderColumn]['data'])) {
                $orderField = $fieldMap[$columns[$orderColumn]['data']] ?? $defaultField;
            }
        }

        return [$orderField, $orderDir];
    }

    private function applyPagination($request, $query)
    {
        $start = max(0, (int) $request->getParam('start', 0));
        $length = (int) $request->getParam('length', 10);

        if ($length < 0) {
            return $query;
        }

        return $query->skip($start)->take(max(1, $length));
    }
}
