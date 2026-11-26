{include file='admin/main.tpl'}

<main class="content">
    <style>
        #start_date,
        #end_date {
            padding-right: 14px;
        }
    </style>
    <div class="content-header ui-content-header">
        <div class="container">
            <h1 class="content-heading">账号统计</h1>
        </div>
    </div>
    <div class="container">
        <section class="content-inner margin-top-no">
            <div class="card">
                <div class="card-main">
                    <div class="card-inner">
                        <p>选择代理账号，查看其名下用户的新开通与续费情况。</p>
                        <p>时间范围留空表示全部时间；新开通/续费按用户历史首笔订单判定。</p>
                        <form method="get" action="/admin/account_stats">
                            <div class="row">
                                <div class="col-sm-4">
                                    <div class="form-group form-group-label control-highlight-custom">
                                        <label class="floating-label" for="salesman_id">代理账号</label>
                                        <select class="form-control maxwidth-edit" id="salesman_id" name="salesman_id">
                                            <option value="0">请选择代理账号</option>
                                            {foreach $salesmen as $salesman}
                                                <option value="{$salesman->id}" {if $salesmanId == $salesman->id}selected{/if}>
                                                    {$salesman->user_name}（ID: {$salesman->id}）
                                                </option>
                                            {/foreach}
                                        </select>
                                    </div>
                                </div>
                                <div class="col-sm-4">
                                    <div class="form-group form-group-label control-highlight-custom">
                                        <label class="floating-label" for="start_date">开始日期</label>
                                        <input class="form-control maxwidth-edit" id="start_date" name="start_date"
                                               type="date" value="{$startDate}">
                                    </div>
                                </div>
                                <div class="col-sm-4">
                                    <div class="form-group form-group-label control-highlight-custom">
                                        <label class="floating-label" for="end_date">结束日期</label>
                                        <input class="form-control maxwidth-edit" id="end_date" name="end_date"
                                               type="date" value="{$endDate}">
                                    </div>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-brand">查看统计</button>
                        </form>
                    </div>
                </div>
            </div>

            {if $selectedSalesman != null}
                <div class="row">
                    <div class="col-sm-6 col-md-3">
                        <div class="card">
                            <div class="card-main">
                                <div class="card-inner text-center">
                                    <p>新开通</p>
                                    <h2>{$newCount}</h2>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <div class="card">
                            <div class="card-main">
                                <div class="card-inner text-center">
                                    <p>续费</p>
                                    <h2>{$renewCount}</h2>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <div class="card">
                            <div class="card-main">
                                <div class="card-inner text-center">
                                    <p>订单总数</p>
                                    <h2>{$totalCount}</h2>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <div class="card">
                            <div class="card-main">
                                <div class="card-inner text-center">
                                    <p>消费金额</p>
                                    <h2>{$totalPrice}</h2>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="card">
                            <div class="card-main">
                                <div class="card-inner">
                                    <h4>新开通套餐</h4>
                                    {if $newShopStats}
                                        <table class="table table-hover">
                                            <thead>
                                            <tr>
                                                <th>套餐</th>
                                                <th>数量</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            {foreach $newShopStats as $stat}
                                                <tr>
                                                    <td>{$stat.name}</td>
                                                    <td>{$stat.count}</td>
                                                </tr>
                                            {/foreach}
                                            </tbody>
                                        </table>
                                    {else}
                                        <p>暂无数据</p>
                                    {/if}
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="card">
                            <div class="card-main">
                                <div class="card-inner">
                                    <h4>续费套餐</h4>
                                    {if $renewShopStats}
                                        <table class="table table-hover">
                                            <thead>
                                            <tr>
                                                <th>套餐</th>
                                                <th>数量</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            {foreach $renewShopStats as $stat}
                                                <tr>
                                                    <td>{$stat.name}</td>
                                                    <td>{$stat.count}</td>
                                                </tr>
                                            {/foreach}
                                            </tbody>
                                        </table>
                                    {else}
                                        <p>暂无数据</p>
                                    {/if}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-main">
                        <div class="card-inner">
                            <h4>订单明细</h4>
                            <p>显示表项:
                                {include file='table/checkbox.tpl'}
                            </p>
                        </div>
                    </div>
                </div>
                <div class="table-responsive">
                    {include file='table/table.tpl'}
                </div>
            {/if}
        </section>
    </div>
</main>

{include file='admin/footer.tpl'}

{if $selectedSalesman != null}
<script>
    {include file='table/js_1.tpl'}
    window.addEventListener('load', () => {
        {include file='table/js_2.tpl'}
    })
</script>
{/if}