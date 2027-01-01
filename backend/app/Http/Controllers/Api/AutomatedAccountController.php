<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AutomatedAccount\UpdateAutomatedAccountsRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AutomatedAccountService;
use Illuminate\Http\JsonResponse;

class AutomatedAccountController extends Controller
{
    public function __construct(private readonly AutomatedAccountService $automatedAccounts) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success($this->automatedAccounts->settings());
    }

    public function update(UpdateAutomatedAccountsRequest $request): JsonResponse
    {
        $settings = $this->automatedAccounts->update($request->validated('accounts'));

        return ApiResponse::success($settings, __('Automated accounts updated successfully.'));
    }
}
