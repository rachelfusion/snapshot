<?php

// Allow requests from any origin
header('Access-Control-Allow-Origin: *');

// Allow specific HTTP methods
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

// Allow specific headers in requests
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Allow credentials (cookies, authorization headers)
header('Access-Control-Allow-Credentials: true');

// Cache preflight response for browsers
header('Access-Control-Max-Age: 86400');  // 24 hours



ini_set('display_errors', 1);
error_reporting(E_ALL);


// Set appropriate headers for JSON response
header('Content-Type: application/json');

// Get the key or contactID parameter from the request
$key = isset($_GET['key']) ? $_GET['key'] : '';
$contactID = isset($_GET['contactID']) ? $_GET['contactID'] : '';

// Validate that either key or contactID was provided
if (empty($key) && empty($contactID)) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Either key or contactID parameter is required'
    ]);
    exit;
}

// Initialize cURL session
$ch = curl_init();

// Build the URL based on which parameter was provided
// The MLPGet.php API requires a 'key' parameter, so we use it accordingly
$apiUrl = "https://fusioneta.com.my/MLPGet.php?";
if (!empty($key)) {
    // If key is provided, use it as the key parameter
    $apiUrl .= "key=" . urlencode($key);
} else {
    // If only contactID is provided, pass it as the key parameter
    $apiUrl .= "key=" . urlencode($contactID);
}

// Set cURL options
curl_setopt($ch, CURLOPT_URL, $apiUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Disable SSL verification (not recommended for production)
curl_setopt($ch, CURLOPT_TIMEOUT, 30); // Set timeout to 30 seconds

// Execute cURL request
$response = curl_exec($ch);

// Check for cURL errors
if (curl_errno($ch)) {
    echo json_encode([
        'status' => 'error',
        'message' => 'cURL Error: ' . curl_error($ch)
    ]);
    curl_close($ch);
    exit;
}

// Get HTTP status code
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

// Close cURL session
curl_close($ch);

// Check if the request was successful
if ($httpCode >= 200 && $httpCode < 300) {
    // Try to decode JSON response
    $data = json_decode($response, true);

    // Check if response is valid JSON
    if (json_last_error() === JSON_ERROR_NONE) {
        // Process the data and calculate totals
        if (isset($data['success']) && $data['success'] === true && isset($data['data'])) {
            $mainData = $data['data'];

            // If contactID was provided and data arrays are empty, fetch from Bitrix24 directly
            if (!empty($contactID) && (empty($mainData['assets']) || empty($mainData['liabilities']) || empty($mainData['cashflow']))) {
                // Fetch assets from Bitrix24
                $assetListParams = [
                    'entityTypeId' => 152,
                    'filter' => ['contactId' => $contactID]
                ];
                $assetListCh = curl_init();
                curl_setopt($assetListCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.list?" . http_build_query($assetListParams));
                curl_setopt($assetListCh, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($assetListCh, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($assetListCh, CURLOPT_TIMEOUT, 30);
                $assetListResponse = curl_exec($assetListCh);
                curl_close($assetListCh);
                $assetListData = json_decode($assetListResponse, true);
                if (isset($assetListData['result']['items'])) {
                    $mainData['assets'] = array_map(function($item) {
                        return [
                            'id' => $item['id'],
                            'title' => $item['title'] ?? '',
                            'opportunity' => $item['opportunity'] ?? 0
                        ];
                    }, $assetListData['result']['items']);
                }

                // Fetch liabilities from Bitrix24
                $liabilityListParams = [
                    'entityTypeId' => 1040,
                    'filter' => ['contactId' => $contactID]
                ];
                $liabilityListCh = curl_init();
                curl_setopt($liabilityListCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.list?" . http_build_query($liabilityListParams));
                curl_setopt($liabilityListCh, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($liabilityListCh, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($liabilityListCh, CURLOPT_TIMEOUT, 30);
                $liabilityListResponse = curl_exec($liabilityListCh);
                curl_close($liabilityListCh);
                $liabilityListData = json_decode($liabilityListResponse, true);
                if (isset($liabilityListData['result']['items'])) {
                    $mainData['liabilities'] = array_map(function($item) {
                        return [
                            'id' => $item['id'],
                            'title' => $item['title'] ?? '',
                            'opportunity' => $item['opportunity'] ?? 0
                        ];
                    }, $liabilityListData['result']['items']);
                }

                // Fetch cashflow from Bitrix24
                $cashflowListParams = [
                    'entityTypeId' => 179,
                    'filter' => ['contactId' => $contactID]
                ];
                $cashflowListCh = curl_init();
                curl_setopt($cashflowListCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.list?" . http_build_query($cashflowListParams));
                curl_setopt($cashflowListCh, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($cashflowListCh, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($cashflowListCh, CURLOPT_TIMEOUT, 30);
                $cashflowListResponse = curl_exec($cashflowListCh);
                curl_close($cashflowListCh);
                $cashflowListData = json_decode($cashflowListResponse, true);

                // DEBUG: Store raw cashflow data to see categoryIds
                $debugCashflowCategories = [];

                if (isset($cashflowListData['result']['items'])) {
                    // Initialize cashflow categories
                    $mainData['cashflow'] = [
                        'income' => [],
                        'expenses' => [],
                        'saving' => [],
                        'commitment' => []
                    ];

                    // Group cashflow items by categoryId (same as MLPGet.php does)
                    foreach ($cashflowListData['result']['items'] as $item) {
                        $cashflowItem = [
                            'id' => $item['id'],
                            'title' => $item['title'] ?? '',
                            'opportunity' => $item['opportunity'] ?? 0,
                            'type' => $item['ufCrm17_1654788062'] ?? ''
                        ];

                        // Categorize based on categoryId (Bitrix24 category for cashflow items)
                        $categoryId = $item['categoryId'] ?? '';

                        // DEBUG: Track categories
                        $debugCashflowCategories[] = [
                            'id' => $item['id'],
                            'title' => $item['title'] ?? '',
                            'categoryId' => $categoryId
                        ];

                        // Map categoryIds to cashflow types (based on actual Bitrix24 categories)
                        switch ($categoryId) {
                            case 45: // Income category
                                $mainData['cashflow']['income'][] = $cashflowItem;
                                break;
                            case 47: // Expenses category
                                $mainData['cashflow']['expenses'][] = $cashflowItem;
                                break;
                            case 117: // Saving category
                                $mainData['cashflow']['saving'][] = $cashflowItem;
                                break;
                            case 119: // Commitment category
                                $mainData['cashflow']['commitment'][] = $cashflowItem;
                                break;
                            case 141: // Support category (treated as commitment)
                                $mainData['cashflow']['commitment'][] = $cashflowItem;
                                break;
                        }
                    }

                    // DEBUG: Add to result for visibility
                    $mainData['_debug_cashflow_categories'] = $debugCashflowCategories;
                }

                // Fetch items with entityTypeId 1050 (Financial Goals and Wealth Protection) from Bitrix24
                $entity1050ListParams = [
                    'entityTypeId' => 1050,
                    'filter' => ['contactId' => $contactID]
                ];
                $entity1050ListCh = curl_init();
                curl_setopt($entity1050ListCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.list?" . http_build_query($entity1050ListParams));
                curl_setopt($entity1050ListCh, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($entity1050ListCh, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($entity1050ListCh, CURLOPT_TIMEOUT, 30);
                $entity1050ListResponse = curl_exec($entity1050ListCh);
                curl_close($entity1050ListCh);
                $entity1050ListData = json_decode($entity1050ListResponse, true);
                if (isset($entity1050ListData['result']['items'])) {
                    // Separate financial goals from wealth protection based on categoryId
                    $mainData['financialGoals'] = [];
                    $mainData['wealthProtection'] = [];

                    foreach ($entity1050ListData['result']['items'] as $item) {
                        $itemData = [
                            'id' => $item['id'],
                            'title' => $item['title'] ?? '',
                            'opportunity' => $item['opportunity'] ?? 0
                        ];

                        // Categorize based on categoryId
                        // Financial goals typically have categoryIds: 51, 52, 53, 54, 55, 56, 57, 58
                        // Wealth protection typically has different categoryIds
                        $categoryId = $item['categoryId'] ?? '';
                        if (in_array($categoryId, [51, 52, 53, 54, 55, 56, 57, 58])) {
                            $mainData['financialGoals'][] = $itemData;
                        } else {
                            $mainData['wealthProtection'][] = $itemData;
                        }
                    }
                }

                // Fetch wealth transfer from Bitrix24
                $wealthTransferListParams = [
                    'entityTypeId' => 1066,
                    'filter' => ['contactId' => $contactID]
                ];
                $wealthTransferListCh = curl_init();
                curl_setopt($wealthTransferListCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.list?" . http_build_query($wealthTransferListParams));
                curl_setopt($wealthTransferListCh, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($wealthTransferListCh, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($wealthTransferListCh, CURLOPT_TIMEOUT, 30);
                $wealthTransferListResponse = curl_exec($wealthTransferListCh);
                curl_close($wealthTransferListCh);
                $wealthTransferListData = json_decode($wealthTransferListResponse, true);
                if (isset($wealthTransferListData['result']['items'])) {
                    $mainData['wealthTransfer'] = array_map(function($item) {
                        return [
                            'id' => $item['id'],
                            'title' => $item['title'] ?? '',
                            'opportunity' => $item['opportunity'] ?? 0
                        ];
                    }, $wealthTransferListData['result']['items']);
                }
            }
            $summary = [];
            
            // Sum assets
            $assetTotal = 0;
            if (isset($mainData['assets']) && is_array($mainData['assets'])) {
                foreach ($mainData['assets'] as $asset) {
                    if (isset($asset['opportunity'])) {
                        $assetTotal += (float)$asset['opportunity'];
                    }
                }
            }
            $summary['asset_total'] = $assetTotal;
            
            // Sum liabilities
            $liabilityTotal = 0;
            if (isset($mainData['liabilities']) && is_array($mainData['liabilities'])) {
                foreach ($mainData['liabilities'] as $liability) {
                    if (isset($liability['opportunity'])) {
                        $liabilityTotal += (float)$liability['opportunity'];
                    }
                }
            }
            $summary['liability_total'] = $liabilityTotal;
            
            // Sum cashflow income
            $incomeTotal = 0;
            if (isset($mainData['cashflow']['income']) && is_array($mainData['cashflow']['income'])) {
                foreach ($mainData['cashflow']['income'] as $income) {
                    if (isset($income['opportunity'])) {
                        $incomeTotal += (float)$income['opportunity'];
                    }
                }
            }
            $summary['income_total'] = $incomeTotal;
            
            // Sum cashflow expenses
            $expensesTotal = 0;
            if (isset($mainData['cashflow']['expenses']) && is_array($mainData['cashflow']['expenses'])) {
                foreach ($mainData['cashflow']['expenses'] as $expense) {
                    if (isset($expense['opportunity'])) {
                        $expensesTotal += (float)$expense['opportunity'];
                    }
                }
            }
            $summary['expenses_total'] = $expensesTotal;
            
            // Sum cashflow saving
            $savingTotal = 0;
            if (isset($mainData['cashflow']['saving']) && is_array($mainData['cashflow']['saving'])) {
                foreach ($mainData['cashflow']['saving'] as $saving) {
                    if (isset($saving['opportunity'])) {
                        $savingTotal += (float)$saving['opportunity'];
                    }
                }
            }
            $summary['saving_total'] = $savingTotal;
            
            // Sum cashflow commitment
            $commitmentTotal = 0;
            if (isset($mainData['cashflow']['commitment']) && is_array($mainData['cashflow']['commitment'])) {
                foreach ($mainData['cashflow']['commitment'] as $commitment) {
                    if (isset($commitment['opportunity'])) {
                        $commitmentTotal += (float)$commitment['opportunity'];
                    }
                }
            }
            $summary['commitment_total'] = $commitmentTotal;
            
            // Create a new response with just the summary and basic contact info
            $result = [
                'success' => true,
                'contact' => isset($mainData['contact']) && !empty($mainData['contact']) ? [
                    'name' => $mainData['contact']['NAME'] ?? '',
                    'id' => $mainData['contact']['ID'] ?? (!empty($contactID) ? $contactID : ''),
                    'email' => isset($mainData['contact']['EMAIL'][0]) ? $mainData['contact']['EMAIL'][0]['VALUE'] : '',
                    'phone' => isset($mainData['contact']['PHONE'][0]) ? $mainData['contact']['PHONE'][0]['VALUE'] : ''
                ] : (!empty($contactID) ? ['id' => $contactID] : []),
                'summary' => $summary
            ];
            
            // Create a snapshot parent record in Bitrix24
            // Use the contactID from the request parameter if available, otherwise from API response
            $contactId = !empty($contactID) ? $contactID : (isset($mainData['contact']['ID']) ? $mainData['contact']['ID'] : '');

            if (!empty($contactId)) {
                // Prepare data for the snapshot parent API call
                $snapshotData = [
                    'entityTypeId' => 1044,
                    'fields' => [
                        'categoryId' => 121,
                        'contactId' => $contactId,
                        'ufCrm51_1744107137' => $assetTotal,
                        'ufCrm51_1744107151' => $liabilityTotal,
                        'ufCrm51_1744107159' => $incomeTotal,
                        'ufCrm51_1744107168' => $expensesTotal,
                        'ufCrm51_1744107199' => $commitmentTotal,
                        'ufCrm51_1744107177' => $savingTotal
                    ]
                ];
                
                // Initialize cURL session for creating snapshot
                $snapCh = curl_init();
                
                // Set cURL options
                curl_setopt($snapCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.add");
                curl_setopt($snapCh, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($snapCh, CURLOPT_POST, true);
                curl_setopt($snapCh, CURLOPT_POSTFIELDS, http_build_query($snapshotData));
                curl_setopt($snapCh, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($snapCh, CURLOPT_TIMEOUT, 30);
                
                // Execute cURL request
                $snapResponse = curl_exec($snapCh);
                $snapHttpCode = curl_getinfo($snapCh, CURLINFO_HTTP_CODE);
                
                // Close cURL session
                curl_close($snapCh);
                
                // Process snapshot creation response
                $snapData = json_decode($snapResponse, true);
                if ($snapHttpCode >= 200 && $snapHttpCode < 300 && json_last_error() === JSON_ERROR_NONE && isset($snapData['result'])) {
                    $result['snapshot_created'] = true;
                    $result['snapshot_id'] = $snapData['result'];
                    $snapshotParentId = null;
                    
                    // Extract the correct snapshot parent ID
                    if (is_array($snapData['result']) && isset($snapData['result']['item']['id'])) {
                        $snapshotParentId = $snapData['result']['item']['id'];
                    } else if (!is_array($snapData['result'])) {
                        $snapshotParentId = $snapData['result'];
                    }
                    
                    // Create snapshot detail - asset for each asset
                    if (!empty($snapshotParentId) && isset($mainData['assets']) && is_array($mainData['assets'])) {
                        $assetDetails = [];

                        foreach ($mainData['assets'] as $asset) {
                            // Fetch full asset data from original Bitrix24 record if ID exists
                            $assetId = isset($asset['id']) ? $asset['id'] : null;
                            $fullAssetData = [];

                            if (!empty($assetId)) {
                                // Initialize cURL session for fetching asset data
                                $fetchAssetCh = curl_init();

                                // Prepare request to get full asset data
                                $fetchAssetParams = [
                                    'entityTypeId' => 152,
                                    'id' => $assetId
                                ];

                                // Set cURL options to fetch asset
                                curl_setopt($fetchAssetCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.get?" . http_build_query($fetchAssetParams));
                                curl_setopt($fetchAssetCh, CURLOPT_RETURNTRANSFER, true);
                                curl_setopt($fetchAssetCh, CURLOPT_SSL_VERIFYPEER, false);
                                curl_setopt($fetchAssetCh, CURLOPT_TIMEOUT, 30);

                                // Execute cURL request
                                $fetchAssetResponse = curl_exec($fetchAssetCh);
                                $fetchAssetHttpCode = curl_getinfo($fetchAssetCh, CURLINFO_HTTP_CODE);

                                // Close cURL session
                                curl_close($fetchAssetCh);

                                // Process fetched asset data
                                if ($fetchAssetHttpCode >= 200 && $fetchAssetHttpCode < 300) {
                                    $fetchedAssetData = json_decode($fetchAssetResponse, true);
                                    if (json_last_error() === JSON_ERROR_NONE && isset($fetchedAssetData['result']['item'])) {
                                        $fullAssetData = $fetchedAssetData['result']['item'];
                                    }
                                }
                            }

                            // Get asset title from fetched data or fallback to MLPGet data
                            $assetTitle = !empty($fullAssetData['title']) ? $fullAssetData['title'] :
                                         (isset($asset['title']) && !empty($asset['title']) ? $asset['title'] : "Asset");

                            // Get asset opportunity from fetched data or fallback to MLPGet data
                            $assetOpportunity = !empty($fullAssetData['opportunity']) ? (float)$fullAssetData['opportunity'] :
                                               (isset($asset['opportunity']) ? (float)$asset['opportunity'] : 0);

                            // Extract asset fields
                            $assetType = !empty($fullAssetData['ufCrm15_1654760474192']) ? $fullAssetData['ufCrm15_1654760474192'] : (isset($asset['assetType']) && !empty($asset['assetType']) ? $asset['assetType'] : '');
                            $assetTypeSpecify = !empty($fullAssetData['ufCrm15_1747639423570']) ? $fullAssetData['ufCrm15_1747639423570'] : (isset($asset['assetTypeSpecify']) && !empty($asset['assetTypeSpecify']) ? $asset['assetTypeSpecify'] : '');
                            $purpose = !empty($fullAssetData['ufCrm15_1743006480684']) ? $fullAssetData['ufCrm15_1743006480684'] : (isset($asset['purpose']) && !empty($asset['purpose']) ? $asset['purpose'] : '');
                            $purposeSpecify = !empty($fullAssetData['ufCrm15_1747460504965']) ? $fullAssetData['ufCrm15_1747460504965'] : (isset($asset['purposeSpecify']) && !empty($asset['purposeSpecify']) ? $asset['purposeSpecify'] : '');
                            $assetClass = !empty($fullAssetData['ufCrm15_1755677642252']) ? $fullAssetData['ufCrm15_1755677642252'] : (isset($asset['assetClass']) && !empty($asset['assetClass']) ? $asset['assetClass'] : '');
                            $expectedReturn = !empty($fullAssetData['ufCrm15_1742442992']) ? $fullAssetData['ufCrm15_1742442992'] : (isset($asset['expectedReturn']) && !empty($asset['expectedReturn']) ? $asset['expectedReturn'] : '');
                            $riskLevel = !empty($fullAssetData['ufCrm15_1742443063']) ? $fullAssetData['ufCrm15_1742443063'] : (isset($asset['riskLevel']) && !empty($asset['riskLevel']) ? $asset['riskLevel'] : '');
                            $currentValue = !empty($fullAssetData['currentValue']) ? $fullAssetData['currentValue'] : (isset($asset['currentValue']) && !empty($asset['currentValue']) ? $asset['currentValue'] : '');
                            $monthlySaving = !empty($fullAssetData['ufCrm15_1654762598271']) ? $fullAssetData['ufCrm15_1654762598271'] : (isset($asset['monthlySaving']) && !empty($asset['monthlySaving']) ? $asset['monthlySaving'] : '');
                            $loanReview = !empty($fullAssetData['ufCrm15_1742443153']) ? $fullAssetData['ufCrm15_1742443153'] : (isset($asset['loanReview']) && !empty($asset['loanReview']) ? $asset['loanReview'] : '');
                            $requiredFinancialDocument = !empty($fullAssetData['ufCrm15_1742443239']) ? $fullAssetData['ufCrm15_1742443239'] : (isset($asset['requiredFinancialDocument']) && !empty($asset['requiredFinancialDocument']) ? $asset['requiredFinancialDocument'] : '');
                            $documentType = !empty($fullAssetData['ufCrm15_1742800444768']) ? $fullAssetData['ufCrm15_1742800444768'] : (isset($asset['documentType']) && !empty($asset['documentType']) ? $asset['documentType'] : '');
                            $accountNumber = !empty($fullAssetData['ufCrm15_1664934377437']) ? $fullAssetData['ufCrm15_1664934377437'] : (isset($asset['accountNumber']) && !empty($asset['accountNumber']) ? $asset['accountNumber'] : '');
                            $ownership = !empty($fullAssetData['ufCrm15_1743005709421']) ? $fullAssetData['ufCrm15_1743005709421'] : (isset($asset['ownership']) && !empty($asset['ownership']) ? $asset['ownership'] : '');
                            $jointHolder = !empty($fullAssetData['ufCrm15_1654762745787']) ? $fullAssetData['ufCrm15_1654762745787'] : (isset($asset['jointHolder']) && !empty($asset['jointHolder']) ? $asset['jointHolder'] : '');
                            $geographical = !empty($fullAssetData['ufCrm15_1744342015']) ? $fullAssetData['ufCrm15_1744342015'] : (isset($asset['geographical']) && !empty($asset['geographical']) ? $asset['geographical'] : '');
                            $localPercent = !empty($fullAssetData['ufCrm15_1744342144']) ? $fullAssetData['ufCrm15_1744342144'] : (isset($asset['localPercent']) && !empty($asset['localPercent']) ? $asset['localPercent'] : '');
                            $foreignPercent = !empty($fullAssetData['ufCrm15_1744342190']) ? $fullAssetData['ufCrm15_1744342190'] : (isset($asset['foreignPercent']) && !empty($asset['foreignPercent']) ? $asset['foreignPercent'] : '');
                            $remarks = !empty($fullAssetData['ufCrm15_1742442662']) ? $fullAssetData['ufCrm15_1742442662'] : (isset($asset['remarks']) && !empty($asset['remarks']) ? $asset['remarks'] : '');
                            $bankName = !empty($fullAssetData['ufCrm15_1654762513663']) ? $fullAssetData['ufCrm15_1654762513663'] : (isset($asset['bankName']) && !empty($asset['bankName']) ? $asset['bankName'] : '');
                            $provider = !empty($fullAssetData['ufCrm15_1654763226213']) ? $fullAssetData['ufCrm15_1654763226213'] : (isset($asset['provider']) && !empty($asset['provider']) ? $asset['provider'] : '');
                            $fundName = !empty($fullAssetData['ufCrm15_1664934283330']) ? $fullAssetData['ufCrm15_1664934283330'] : (isset($asset['fundName']) && !empty($asset['fundName']) ? $asset['fundName'] : '');
                            $address = !empty($fullAssetData['ufCrm15_1654762526715']) ? $fullAssetData['ufCrm15_1654762526715'] : (isset($asset['address']) && !empty($asset['address']) ? $asset['address'] : '');
                            $maturityDate = !empty($fullAssetData['ufCrm15_1654762613368']) ? $fullAssetData['ufCrm15_1654762613368'] : (isset($asset['maturityDate']) && !empty($asset['maturityDate']) ? $asset['maturityDate'] : '');
                            $contributionPercent = !empty($fullAssetData['ufCrm15_1654762759587']) ? $fullAssetData['ufCrm15_1654762759587'] : (isset($asset['contributionPercent']) && !empty($asset['contributionPercent']) ? $asset['contributionPercent'] : '');
                            $shariahConventional = !empty($fullAssetData['ufCrm15_1743005995379']) ? $fullAssetData['ufCrm15_1743005995379'] : (isset($asset['shariahConventional']) && !empty($asset['shariahConventional']) ? $asset['shariahConventional'] : '');
                            $sourceOfFund = !empty($fullAssetData['ufCrm15_1743005882149']) ? $fullAssetData['ufCrm15_1743005882149'] : (isset($asset['sourceOfFund']) && !empty($asset['sourceOfFund']) ? $asset['sourceOfFund'] : '');
                            $monthlyRentalIncome = !empty($fullAssetData['ufCrm15_1742445559']) ? $fullAssetData['ufCrm15_1742445559'] : (isset($asset['monthlyRentalIncome']) && !empty($asset['monthlyRentalIncome']) ? $asset['monthlyRentalIncome'] : '');

                            // Prepare data for asset detail creation using fetched data
                            $assetDetailData = [
                                'entityTypeId' => 1044,
                                'fields' => [
                                    'categoryId' => 123,
                                    'ufCrm51_1743695512118' => $snapshotParentId,
                                    'title' => $assetTitle,
                                    'ufCrm51_1744107137' => $assetOpportunity,
                                    'ufCrm51_1763521026992' => $assetType,
                                    'ufCrm51_1763521082301' => $assetTypeSpecify,
                                    'ufCrm51_1763609762177' => $purpose,
                                    'ufCrm51_1763538893255' => $purposeSpecify,
                                    'ufCrm51_1763538932993' => $assetClass,
                                    'ufCrm51_1763538965153' => $expectedReturn,
                                    'ufCrm51_1763538982259' => $riskLevel,
                                    'ufCrm51_1763538995984' => $currentValue,
                                    'ufCrm51_1763539008406' => $monthlySaving,
                                    'ufCrm51_1763539022334' => $loanReview,
                                    'ufCrm51_1763539052771' => $requiredFinancialDocument,
                                    'ufCrm51_1763539132020' => $documentType,
                                    'ufCrm51_1763539167560' => $accountNumber,
                                    'ufCrm51_1763539334215' => $ownership,
                                    'ufCrm51_1763539346579' => $jointHolder,
                                    'ufCrm51_1763539358234' => $geographical,
                                    'ufCrm51_1763539369734' => $localPercent,
                                    'ufCrm51_1763539409236' => $foreignPercent,
                                    'ufCrm51_1763539431211' => $remarks,
                                    'ufCrm51_1763539446705' => $bankName,
                                    'ufCrm51_1763539464286' => $provider,
                                    'ufCrm51_1763539480963' => $fundName,
                                    'ufCrm51_1763539494021' => $address,
                                    'ufCrm51_1763539505369' => $maturityDate,
                                    'ufCrm51_1763539517191' => $contributionPercent,
                                    'ufCrm51_1763539529016' => $shariahConventional,
                                    'ufCrm51_1763539541426' => $sourceOfFund,
                                    'ufCrm51_1763617075536' => $monthlyRentalIncome
                                ]
                            ];
                            
                            // Initialize cURL session for creating asset detail
                            $assetCh = curl_init();
                            
                            // Set cURL options
                            curl_setopt($assetCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.add");
                            curl_setopt($assetCh, CURLOPT_RETURNTRANSFER, true);
                            curl_setopt($assetCh, CURLOPT_POST, true);
                            curl_setopt($assetCh, CURLOPT_POSTFIELDS, http_build_query($assetDetailData));
                            curl_setopt($assetCh, CURLOPT_SSL_VERIFYPEER, false);
                            curl_setopt($assetCh, CURLOPT_TIMEOUT, 30);
                            
                            // Execute cURL request
                            $assetResponse = curl_exec($assetCh);
                            $assetHttpCode = curl_getinfo($assetCh, CURLINFO_HTTP_CODE);
                            
                            // Close cURL session
                            curl_close($assetCh);
                            
                            // Process asset detail creation response
                            $assetData = json_decode($assetResponse, true);
                            if ($assetHttpCode >= 200 && $assetHttpCode < 300 && json_last_error() === JSON_ERROR_NONE && isset($assetData['result'])) {
                                $assetDetails[] = [
                                    'title' => $assetTitle,
                                    'opportunity' => $assetOpportunity,
                                    'created' => true,
                                    'id' => $assetData['result'],
                                    'assetType' => $assetType,
                                    'assetTypeSpecify' => $assetTypeSpecify,
                                    'purpose' => $purpose,
                                    'purposeSpecify' => $purposeSpecify,
                                    'assetClass' => $assetClass,
                                    'expectedReturn' => $expectedReturn,
                                    'riskLevel' => $riskLevel,
                                    'currentValue' => $currentValue,
                                    'monthlySaving' => $monthlySaving,
                                    'loanReview' => $loanReview,
                                    'requiredFinancialDocument' => $requiredFinancialDocument,
                                    'documentType' => $documentType,
                                    'accountNumber' => $accountNumber,
                                    'ownership' => $ownership,
                                    'jointHolder' => $jointHolder,
                                    'geographical' => $geographical,
                                    'localPercent' => $localPercent,
                                    'foreignPercent' => $foreignPercent,
                                    'remarks' => $remarks,
                                    'bankName' => $bankName,
                                    'provider' => $provider,
                                    'fundName' => $fundName,
                                    'address' => $address,
                                    'maturityDate' => $maturityDate,
                                    'contributionPercent' => $contributionPercent,
                                    'shariahConventional' => $shariahConventional,
                                    'sourceOfFund' => $sourceOfFund,
                                    'monthlyRentalIncome' => $monthlyRentalIncome
                                ];
                            } else {
                                $assetDetails[] = [
                                    'title' => $assetTitle,
                                    'opportunity' => $assetOpportunity,
                                    'created' => false,
                                    'error' => 'Failed to create asset detail record',
                                    'response' => $assetResponse
                                ];
                                // Log the error for debugging
                                error_log('Asset detail creation failed: ' . $assetResponse);
                            }
                        }
                        
                        $result['asset_details'] = $assetDetails;
                        $result['asset_details_count'] = count($assetDetails);
                    }
                    
                    // Create snapshot detail - liability for each liability
                    if (!empty($snapshotParentId) && isset($mainData['liabilities']) && is_array($mainData['liabilities'])) {
                        $liabilityDetails = [];

                        foreach ($mainData['liabilities'] as $liability) {
                            // Fetch full liability data from original Bitrix24 record if ID exists
                            $liabilityId = isset($liability['id']) ? $liability['id'] : null;
                            $fullLiabilityData = [];

                            if (!empty($liabilityId)) {
                                // Initialize cURL session for fetching liability data
                                $fetchLiabilityCh = curl_init();

                                // Prepare request to get full liability data
                                $fetchLiabilityParams = [
                                    'entityTypeId' => 1040,
                                    'id' => $liabilityId
                                ];

                                // Set cURL options to fetch liability
                                curl_setopt($fetchLiabilityCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.get?" . http_build_query($fetchLiabilityParams));
                                curl_setopt($fetchLiabilityCh, CURLOPT_RETURNTRANSFER, true);
                                curl_setopt($fetchLiabilityCh, CURLOPT_SSL_VERIFYPEER, false);
                                curl_setopt($fetchLiabilityCh, CURLOPT_TIMEOUT, 30);

                                // Execute cURL request
                                $fetchLiabilityResponse = curl_exec($fetchLiabilityCh);
                                $fetchLiabilityHttpCode = curl_getinfo($fetchLiabilityCh, CURLINFO_HTTP_CODE);

                                // Close cURL session
                                curl_close($fetchLiabilityCh);

                                // Process fetched liability data
                                if ($fetchLiabilityHttpCode >= 200 && $fetchLiabilityHttpCode < 300) {
                                    $fetchedLiabilityData = json_decode($fetchLiabilityResponse, true);
                                    if (json_last_error() === JSON_ERROR_NONE && isset($fetchedLiabilityData['result']['item'])) {
                                        $fullLiabilityData = $fetchedLiabilityData['result']['item'];
                                    }
                                }
                            }

                            // Get liability title from fetched data or fallback to MLPGet data
                            $liabilityTitle = !empty($fullLiabilityData['title']) ? $fullLiabilityData['title'] :
                                            (isset($liability['title']) && !empty($liability['title']) ? $liability['title'] : "Liability");

                            // Get liability opportunity from fetched data or fallback to MLPGet data
                            $liabilityOpportunity = !empty($fullLiabilityData['opportunity']) ? (float)$fullLiabilityData['opportunity'] :
                                                   (isset($liability['opportunity']) ? (float)$liability['opportunity'] : 0);

                            // Extract liability fields
                            $liabilityType = !empty($fullLiabilityData['title']) ? $fullLiabilityData['title'] : (isset($liability['liabilityType']) && !empty($liability['liabilityType']) ? $liability['liabilityType'] : '');
                            $liabilityTypeSpecify = !empty($fullLiabilityData['ufCrm49_1747641948198']) ? $fullLiabilityData['ufCrm49_1747641948198'] : (isset($liability['liabilityTypeSpecify']) && !empty($liability['liabilityTypeSpecify']) ? $liability['liabilityTypeSpecify'] : '');
                            $bankName = !empty($fullLiabilityData['ufCrm49_1742455142']) ? $fullLiabilityData['ufCrm49_1742455142'] : (isset($liability['bankName']) && !empty($liability['bankName']) ? $liability['bankName'] : '');
                            $currentOutstanding = !empty($fullLiabilityData['opportunity']) ? $fullLiabilityData['opportunity'] : (isset($liability['currentOutstanding']) && !empty($liability['currentOutstanding']) ? $liability['currentOutstanding'] : '');
                            $monthlyRepayment = !empty($fullLiabilityData['ufCrm49_1742455174']) ? $fullLiabilityData['ufCrm49_1742455174'] : (isset($liability['monthlyRepayment']) && !empty($liability['monthlyRepayment']) ? $liability['monthlyRepayment'] : '');
                            $loanReview = !empty($fullLiabilityData['ufCrm49_1742455189']) ? $fullLiabilityData['ufCrm49_1742455189'] : (isset($liability['loanReview']) && !empty($liability['loanReview']) ? $liability['loanReview'] : '');
                            $interestRate = !empty($fullLiabilityData['ufCrm49_1742455243']) ? $fullLiabilityData['ufCrm49_1742455243'] : (isset($liability['interestRate']) && !empty($liability['interestRate']) ? $liability['interestRate'] : '');
                            $initialAmount = !empty($fullLiabilityData['ufCrm49_1742455288']) ? $fullLiabilityData['ufCrm49_1742455288'] : (isset($liability['initialAmount']) && !empty($liability['initialAmount']) ? $liability['initialAmount'] : '');
                            $beginDate = !empty($fullLiabilityData['ufCrm49_1742455324']) ? $fullLiabilityData['ufCrm49_1742455324'] : (isset($liability['beginDate']) && !empty($liability['beginDate']) ? $liability['beginDate'] : '');
                            $endDate = !empty($fullLiabilityData['ufCrm49_1742455341']) ? $fullLiabilityData['ufCrm49_1742455341'] : (isset($liability['endDate']) && !empty($liability['endDate']) ? $liability['endDate'] : '');
                            $requiredFinancialDocuments = !empty($fullLiabilityData['ufCrm49_1742455440']) ? $fullLiabilityData['ufCrm49_1742455440'] : (isset($liability['requiredFinancialDocuments']) && !empty($liability['requiredFinancialDocuments']) ? $liability['requiredFinancialDocuments'] : '');
                            $documentType = !empty($fullLiabilityData['ufCrm49_1742802036']) ? $fullLiabilityData['ufCrm49_1742802036'] : (isset($liability['documentType']) && !empty($liability['documentType']) ? $liability['documentType'] : '');
                            $jointHolder = !empty($fullLiabilityData['ufCrm49_1742455630']) ? $fullLiabilityData['ufCrm49_1742455630'] : (isset($liability['jointHolder']) && !empty($liability['jointHolder']) ? $liability['jointHolder'] : '');
                            $remarks = !empty($fullLiabilityData['ufCrm49_1742455662']) ? $fullLiabilityData['ufCrm49_1742455662'] : (isset($liability['remarks']) && !empty($liability['remarks']) ? $liability['remarks'] : '');

                            // Prepare data for liability detail creation using fetched data
                            $liabilityDetailData = [
                                'entityTypeId' => 1044,
                                'fields' => [
                                    'categoryId' => 125,
                                    'ufCrm51_1743695512118' => $snapshotParentId,
                                    'title' => $liabilityTitle,
                                    'ufCrm51_1744107151' => $liabilityOpportunity,
                                    'ufCrm51_1763609915684' => $liabilityType,
                                    'ufCrm51_1763609934865' => $liabilityTypeSpecify,
                                    'ufCrm51_1763539431211' => $bankName,
                                    'ufCrm51_1763610142619' => $currentOutstanding,
                                    'ufCrm51_1763610180499' => $monthlyRepayment,
                                    'ufCrm51_1763539022334' => $loanReview,
                                    'ufCrm51_1763610333239' => $interestRate,
                                    'ufCrm51_1763610381307' => $initialAmount,
                                    'ufCrm51_1763610590489' => $beginDate,
                                    'ufCrm51_1763610611332' => $endDate,
                                    'ufCrm51_1763539035821' => $requiredFinancialDocuments,
                                    'ufCrm51_1763539052771' => $documentType,
                                    'ufCrm51_1763539334215' => $jointHolder,
                                    'ufCrm51_1763539409236' => $remarks
                                ]
                            ];
                            
                            // Initialize cURL session for creating liability detail
                            $liabilityCh = curl_init();
                            
                            // Set cURL options
                            curl_setopt($liabilityCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.add");
                            curl_setopt($liabilityCh, CURLOPT_RETURNTRANSFER, true);
                            curl_setopt($liabilityCh, CURLOPT_POST, true);
                            curl_setopt($liabilityCh, CURLOPT_POSTFIELDS, http_build_query($liabilityDetailData));
                            curl_setopt($liabilityCh, CURLOPT_SSL_VERIFYPEER, false);
                            curl_setopt($liabilityCh, CURLOPT_TIMEOUT, 30);
                            
                            // Execute cURL request
                            $liabilityResponse = curl_exec($liabilityCh);
                            $liabilityHttpCode = curl_getinfo($liabilityCh, CURLINFO_HTTP_CODE);
                            
                            // Close cURL session
                            curl_close($liabilityCh);
                            
                            // Process liability detail creation response
                            $liabilityData = json_decode($liabilityResponse, true);
                            if ($liabilityHttpCode >= 200 && $liabilityHttpCode < 300 && json_last_error() === JSON_ERROR_NONE && isset($liabilityData['result'])) {
                                $liabilityDetails[] = [
                                    'title' => $liabilityTitle,
                                    'opportunity' => $liabilityOpportunity,
                                    'created' => true,
                                    'id' => $liabilityData['result']
                                ];
                            } else {
                                $liabilityDetails[] = [
                                    'title' => $liabilityTitle,
                                    'opportunity' => $liabilityOpportunity,
                                    'created' => false,
                                    'error' => 'Failed to create liability detail record',
                                    'response' => $liabilityResponse
                                ];
                                // Log the error for debugging
                                error_log('Liability detail creation failed: ' . $liabilityResponse);
                            }
                        }
                        
                        $result['liability_details'] = $liabilityDetails;
                        $result['liability_details_count'] = count($liabilityDetails);
                    }
                    
                    // Create snapshot detail - cashflow for each category (income, expenses, saving, commitment)
                    if (!empty($snapshotParentId) && isset($mainData['cashflow'])) {
                        $cashflowDetails = [];
                        $cashflowCategories = ['income', 'expenses', 'saving', 'commitment'];

                        foreach ($cashflowCategories as $category) {
                            if (isset($mainData['cashflow'][$category]) && is_array($mainData['cashflow'][$category])) {
                                foreach ($mainData['cashflow'][$category] as $item) {
                                    // Fetch full cashflow data from original Bitrix24 record if ID exists
                                    $cashflowId = isset($item['id']) ? $item['id'] : null;
                                    $fullCashflowData = [];

                                    if (!empty($cashflowId)) {
                                        // Initialize cURL session for fetching cashflow data
                                        $fetchCashflowCh = curl_init();

                                        // Prepare request to get full cashflow data
                                        $fetchCashflowParams = [
                                            'entityTypeId' => 179,
                                            'id' => $cashflowId
                                        ];

                                        // Set cURL options to fetch cashflow
                                        curl_setopt($fetchCashflowCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.get?" . http_build_query($fetchCashflowParams));
                                        curl_setopt($fetchCashflowCh, CURLOPT_RETURNTRANSFER, true);
                                        curl_setopt($fetchCashflowCh, CURLOPT_SSL_VERIFYPEER, false);
                                        curl_setopt($fetchCashflowCh, CURLOPT_TIMEOUT, 30);

                                        // Execute cURL request
                                        $fetchCashflowResponse = curl_exec($fetchCashflowCh);
                                        $fetchCashflowHttpCode = curl_getinfo($fetchCashflowCh, CURLINFO_HTTP_CODE);

                                        // Close cURL session
                                        curl_close($fetchCashflowCh);

                                        // Process fetched cashflow data
                                        if ($fetchCashflowHttpCode >= 200 && $fetchCashflowHttpCode < 300) {
                                            $fetchedCashflowData = json_decode($fetchCashflowResponse, true);
                                            if (json_last_error() === JSON_ERROR_NONE && isset($fetchedCashflowData['result']['item'])) {
                                                $fullCashflowData = $fetchedCashflowData['result']['item'];
                                            }
                                        }
                                    }

                                    // Get item title from fetched data or fallback to MLPGet data
                                    $itemTitle = !empty($fullCashflowData['title']) ? $fullCashflowData['title'] :
                                                (isset($item['title']) && !empty($item['title']) ? $item['title'] : ucfirst($category) . " Item");

                                    // Get item opportunity from fetched data or fallback to MLPGet data
                                    $itemOpportunity = !empty($fullCashflowData['opportunity']) ? (float)$fullCashflowData['opportunity'] :
                                                      (isset($item['opportunity']) ? (float)$item['opportunity'] : 0);

                                    // Extract cashflow fields
                                    $incomeSource = !empty($fullCashflowData['title']) ? $fullCashflowData['title'] : (isset($item['incomeSource']) && !empty($item['incomeSource']) ? $item['incomeSource'] : '');
                                    $pleaseSpecify = !empty($fullCashflowData['ufCrm27_1747206506862']) ? $fullCashflowData['ufCrm27_1747206506862'] : (isset($item['pleaseSpecify']) && !empty($item['pleaseSpecify']) ? $item['pleaseSpecify'] : '');
                                    $subjectToEPF = !empty($fullCashflowData['ufCrm27_1742803829747']) ? $fullCashflowData['ufCrm27_1742803829747'] : (isset($item['subjectToEPF']) && !empty($item['subjectToEPF']) ? $item['subjectToEPF'] : '');
                                    $subjectToTax = !empty($fullCashflowData['ufCrm27_1742803841292']) ? $fullCashflowData['ufCrm27_1742803841292'] : (isset($item['subjectToTax']) && !empty($item['subjectToTax']) ? $item['subjectToTax'] : '');
                                    $pensionIsIncluded = !empty($fullCashflowData['ufCrm27_1742803917371']) ? $fullCashflowData['ufCrm27_1742803917371'] : (isset($item['pensionIsIncluded']) && !empty($item['pensionIsIncluded']) ? $item['pensionIsIncluded'] : '');
                                    $increment = !empty($fullCashflowData['ufCrm27_1742803967008']) ? $fullCashflowData['ufCrm27_1742803967008'] : (isset($item['increment']) && !empty($item['increment']) ? $item['increment'] : '');
                                    $notes = !empty($fullCashflowData['ufCrm27_1742803981172']) ? $fullCashflowData['ufCrm27_1742803981172'] : (isset($item['notes']) && !empty($item['notes']) ? $item['notes'] : '');
                                    $expensesCategory = !empty($fullCashflowData['ufCrm27_1742806398028']) ? $fullCashflowData['ufCrm27_1742806398028'] : (isset($item['expensesCategory']) && !empty($item['expensesCategory']) ? $item['expensesCategory'] : '');
                                    $expensesTitle = !empty($fullCashflowData['title']) ? $fullCashflowData['title'] : (isset($item['expensesTitle']) && !empty($item['expensesTitle']) ? $item['expensesTitle'] : '');
                                    $retirementExpenses = !empty($fullCashflowData['ufCrm27_1742804894916']) ? $fullCashflowData['ufCrm27_1742804894916'] : (isset($item['retirementExpenses']) && !empty($item['retirementExpenses']) ? $item['retirementExpenses'] : '');
                                    $inflationRate = !empty($fullCashflowData['ufCrm27_1751609417130']) ? $fullCashflowData['ufCrm27_1751609417130'] : (isset($item['inflationRate']) && !empty($item['inflationRate']) ? $item['inflationRate'] : '');
                                    $age = !empty($fullCashflowData['ufCrm27_1751609439829']) ? $fullCashflowData['ufCrm27_1751609439829'] : (isset($item['age']) && !empty($item['age']) ? $item['age'] : '');
                                    $savingType = !empty($fullCashflowData['ufCrm27_1743693336171']) ? $fullCashflowData['ufCrm27_1743693336171'] : (isset($item['savingType']) && !empty($item['savingType']) ? $item['savingType'] : '');
                                    $savingDetail = !empty($fullCashflowData['ufCrm27_1760673033662']) ? $fullCashflowData['ufCrm27_1760673033662'] : (isset($item['savingDetail']) && !empty($item['savingDetail']) ? $item['savingDetail'] : '');
                                    $commitmentCategory = !empty($fullCashflowData['ufCrm27_1742809052203']) ? $fullCashflowData['ufCrm27_1742809052203'] : (isset($item['commitmentCategory']) && !empty($item['commitmentCategory']) ? $item['commitmentCategory'] : '');
                                    $commitmentDetail = !empty($fullCashflowData['ufCrm27_1760673033662']) ? $fullCashflowData['ufCrm27_1760673033662'] : (isset($item['commitmentDetail']) && !empty($item['commitmentDetail']) ? $item['commitmentDetail'] : '');
                                    $supportCategory = !empty($fullCashflowData['ufCrm27_1753256139433']) ? $fullCashflowData['ufCrm27_1753256139433'] : (isset($item['supportCategory']) && !empty($item['supportCategory']) ? $item['supportCategory'] : '');
                                    $supportDetail = !empty($fullCashflowData['ufCrm27_1760673033662']) ? $fullCashflowData['ufCrm27_1760673033662'] : (isset($item['supportDetail']) && !empty($item['supportDetail']) ? $item['supportDetail'] : '');
                                    $personalFamily = !empty($fullCashflowData['ufCrm27_1742806865669']) ? $fullCashflowData['ufCrm27_1742806865669'] : (isset($item['personalFamily']) && !empty($item['personalFamily']) ? $item['personalFamily'] : '');
                                    $subcategory = !empty($fullCashflowData['ufCrm27_1760673033662']) ? $fullCashflowData['ufCrm27_1760673033662'] : (isset($item['subcategory']) && !empty($item['subcategory']) ? $item['subcategory'] : '');
                                    $amount = !empty($fullCashflowData['opportunity']) ? $fullCashflowData['opportunity'] : (isset($item['amount']) && !empty($item['amount']) ? $item['amount'] : '');
                                    $frequency = !empty($fullCashflowData['ufCrm27_1742803893546']) ? $fullCashflowData['ufCrm27_1742803893546'] : (isset($item['frequency']) && !empty($item['frequency']) ? $item['frequency'] : '');

                                    // Prepare data mapping for each category type
                                    $fieldMapping = [
                                        'income' => 'ufCrm51_1744107159',
                                        'expenses' => 'ufCrm51_1744107168',
                                        'saving' => 'ufCrm51_1744107177',
                                        'commitment' => 'ufCrm51_1744107199'
                                    ];

                                    // Create fields array
                                    $fields = [
                                        'categoryId' => 127,
                                        'ufCrm51_1743695512118' => $snapshotParentId,
                                        'title' => $itemTitle,

                                        // Income fields
                                        'ufCrm51_1763616936389' => $incomeSource,
                                        'ufCrm51_1763616962395' => $pleaseSpecify,
                                        'ufCrm51_1763617143052' => $subjectToEPF,
                                        'ufCrm51_1763617288330' => $subjectToTax,
                                        'ufCrm51_1763617320079' => $pensionIsIncluded,
                                        'ufCrm51_1763617353776' => $increment,
                                        'ufCrm51_1763617365463' => $notes,

                                        // Expenses fields
                                        'ufCrm51_1763617534702' => $expensesCategory,
                                        'ufCrm51_1763617667654' => $expensesTitle,
                                        'ufCrm51_1763617717047' => $retirementExpenses,
                                        'ufCrm51_1763617783600' => $inflationRate,
                                        'ufCrm51_1763617793520' => $age,

                                        // Saving fields
                                        'ufCrm51_1763617969555' => $savingType,
                                        'ufCrm51_1763618004523' => $savingDetail,

                                        // Commitment fields
                                        'ufCrm51_1763618320095' => $commitmentCategory,
                                        'ufCrm51_1763618357141' => $commitmentDetail,

                                        // Support fields
                                        'ufCrm51_1763618506017' => $supportCategory,
                                        'ufCrm51_1763618521717' => $supportDetail,

                                        // Common fields (used across multiple categories)
                                        'ufCrm51_1763617495515' => $personalFamily,
                                        'ufCrm51_1763617604400' => $subcategory,
                                        'ufCrm51_1763617075536' => $amount,
                                        'ufCrm51_1763617123340' => $frequency
                                    ];

                                    // Add the opportunity value to the correct field based on category
                                    $fields[$fieldMapping[$category]] = $itemOpportunity;

                                    // Prepare data for cashflow detail creation
                                    $cashflowDetailData = [
                                        'entityTypeId' => 1044,
                                        'fields' => $fields
                                    ];
                                    
                                    // Initialize cURL session for creating cashflow detail
                                    $cashflowCh = curl_init();
                                    
                                    // Set cURL options
                                    curl_setopt($cashflowCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.add");
                                    curl_setopt($cashflowCh, CURLOPT_RETURNTRANSFER, true);
                                    curl_setopt($cashflowCh, CURLOPT_POST, true);
                                    curl_setopt($cashflowCh, CURLOPT_POSTFIELDS, http_build_query($cashflowDetailData));
                                    curl_setopt($cashflowCh, CURLOPT_SSL_VERIFYPEER, false);
                                    curl_setopt($cashflowCh, CURLOPT_TIMEOUT, 30);
                                    
                                    // Execute cURL request
                                    $cashflowResponse = curl_exec($cashflowCh);
                                    $cashflowHttpCode = curl_getinfo($cashflowCh, CURLINFO_HTTP_CODE);
                                    
                                    // Close cURL session
                                    curl_close($cashflowCh);
                                    
                                    // Process cashflow detail creation response
                                    $cashflowData = json_decode($cashflowResponse, true);
                                    if ($cashflowHttpCode >= 200 && $cashflowHttpCode < 300 && json_last_error() === JSON_ERROR_NONE && isset($cashflowData['result'])) {
                                        $cashflowDetails[] = [
                                            'category' => $category,
                                            'title' => $itemTitle,
                                            'opportunity' => $itemOpportunity,
                                            'created' => true,
                                            'id' => $cashflowData['result']
                                        ];
                                    } else {
                                        $cashflowDetails[] = [
                                            'category' => $category,
                                            'title' => $itemTitle,
                                            'opportunity' => $itemOpportunity,
                                            'created' => false,
                                            'error' => 'Failed to create cashflow detail record',
                                            'response' => $cashflowResponse
                                        ];
                                        // Log the error for debugging
                                        error_log('Cashflow detail creation failed: ' . $cashflowResponse);
                                    }
                                }
                            }
                        }
                        
                        $result['cashflow_details'] = $cashflowDetails;
                        $result['cashflow_details_count'] = count($cashflowDetails);
                    }
                // Create snapshot detail - financial goals for each goal
                if (!empty($snapshotParentId) && isset($mainData['financialGoals']) && is_array($mainData['financialGoals'])) {
                    $financialGoalDetails = [];

                    foreach ($mainData['financialGoals'] as $goal) {
                        // Fetch full financial goal data from original Bitrix24 record if ID exists
                        $goalId = isset($goal['id']) ? $goal['id'] : null;
                        $fullGoalData = [];

                        if (!empty($goalId)) {
                            // Initialize cURL session for fetching goal data
                            $fetchGoalCh = curl_init();

                            // Prepare request to get full goal data
                            $fetchGoalParams = [
                                'entityTypeId' => 1050,
                                'id' => $goalId
                            ];

                            // Set cURL options to fetch goal
                            curl_setopt($fetchGoalCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.get?" . http_build_query($fetchGoalParams));
                            curl_setopt($fetchGoalCh, CURLOPT_RETURNTRANSFER, true);
                            curl_setopt($fetchGoalCh, CURLOPT_SSL_VERIFYPEER, false);
                            curl_setopt($fetchGoalCh, CURLOPT_TIMEOUT, 30);

                            // Execute cURL request
                            $fetchGoalResponse = curl_exec($fetchGoalCh);
                            $fetchGoalHttpCode = curl_getinfo($fetchGoalCh, CURLINFO_HTTP_CODE);

                            // Close cURL session
                            curl_close($fetchGoalCh);

                            // Process fetched goal data
                            if ($fetchGoalHttpCode >= 200 && $fetchGoalHttpCode < 300) {
                                $fetchedGoalData = json_decode($fetchGoalResponse, true);
                                if (json_last_error() === JSON_ERROR_NONE && isset($fetchedGoalData['result']['item'])) {
                                    $fullGoalData = $fetchedGoalData['result']['item'];
                                }
                            }
                        }

                        // Get goal title from fetched data or fallback to MLPGet data
                        $goalTitle = !empty($fullGoalData['title']) ? $fullGoalData['title'] :
                                    (isset($goal['title']) && !empty($goal['title']) ? $goal['title'] : "Financial Goal");

                        // Get goal opportunity from fetched data or fallback to MLPGet data
                        $goalOpportunity = !empty($fullGoalData['opportunity']) ? (float)$fullGoalData['opportunity'] :
                                          (isset($goal['opportunity']) ? (float)$goal['opportunity'] : 0);

                        // Extract financial goal fields
                        $goalType = !empty($fullGoalData['title']) ? $fullGoalData['title'] : (isset($goal['goalType']) && !empty($goal['goalType']) ? $goal['goalType'] : '');
                        $otherGoals = !empty($fullGoalData['ufCrm53_1747715267177']) ? $fullGoalData['ufCrm53_1747715267177'] : (isset($goal['otherGoals']) && !empty($goal['otherGoals']) ? $goal['otherGoals'] : '');
                        $selectChild = !empty($fullGoalData['UF_CRM_53_1751621843']) ? $fullGoalData['UF_CRM_53_1751621843'] : (isset($goal['selectChild']) && !empty($goal['selectChild']) ? $goal['selectChild'] : '');
                        $nameOfChild = !empty($fullGoalData['ufCrm53_1745478967684']) ? $fullGoalData['ufCrm53_1745478967684'] : (isset($goal['nameOfChild']) && !empty($goal['nameOfChild']) ? $goal['nameOfChild'] : '');
                        $levelOfEducation = !empty($fullGoalData['ufCrm53_1745478983865']) ? $fullGoalData['ufCrm53_1745478983865'] : (isset($goal['levelOfEducation']) && !empty($goal['levelOfEducation']) ? $goal['levelOfEducation'] : '');
                        $entryAge = !empty($fullGoalData['ufCrm53_1745479006452']) ? $fullGoalData['ufCrm53_1745479006452'] : (isset($goal['entryAge']) && !empty($goal['entryAge']) ? $goal['entryAge'] : '');
                        $currentAgeOfChild = !empty($fullGoalData['ufCrm53_1745479025815']) ? $fullGoalData['ufCrm53_1745479025815'] : (isset($goal['currentAgeOfChild']) && !empty($goal['currentAgeOfChild']) ? $goal['currentAgeOfChild'] : '');
                        $noOfYearsToTertiaryEducation = !empty($fullGoalData['ufCrm53_1746406732']) ? $fullGoalData['ufCrm53_1746406732'] : (isset($goal['noOfYearsToTertiaryEducation']) && !empty($goal['noOfYearsToTertiaryEducation']) ? $goal['noOfYearsToTertiaryEducation'] : '');
                        $planningFor = !empty($fullGoalData['ufCrm53_1745479017875']) ? $fullGoalData['ufCrm53_1745479017875'] : (isset($goal['planningFor']) && !empty($goal['planningFor']) ? $goal['planningFor'] : '');
                        $livingExpenses = !empty($fullGoalData['ufCrm53_1745479062927']) ? $fullGoalData['ufCrm53_1745479062927'] : (isset($goal['livingExpenses']) && !empty($goal['livingExpenses']) ? $goal['livingExpenses'] : '');
                        $travelTransportExpenses = !empty($fullGoalData['ufCrm53_1745479076561']) ? $fullGoalData['ufCrm53_1745479076561'] : (isset($goal['travelTransportExpenses']) && !empty($goal['travelTransportExpenses']) ? $goal['travelTransportExpenses'] : '');
                        $necessities = !empty($fullGoalData['ufCrm53_1745479086999']) ? $fullGoalData['ufCrm53_1745479086999'] : (isset($goal['necessities']) && !empty($goal['necessities']) ? $goal['necessities'] : '');
                        $otherExpenses = !empty($fullGoalData['ufCrm53_1745479095551']) ? $fullGoalData['ufCrm53_1745479095551'] : (isset($goal['otherExpenses']) && !empty($goal['otherExpenses']) ? $goal['otherExpenses'] : '');
                        $priority = !empty($fullGoalData['ufCrm53_1745196292772']) ? $fullGoalData['ufCrm53_1745196292772'] : (isset($goal['priority']) && !empty($goal['priority']) ? $goal['priority'] : '');
                        $currentAge = !empty($fullGoalData['ufCrm53_1746406677']) ? $fullGoalData['ufCrm53_1746406677'] : (isset($goal['currentAge']) && !empty($goal['currentAge']) ? $goal['currentAge'] : '');
                        $targetRetirementAge = !empty($fullGoalData['ufCrm53_1745196310080']) ? $fullGoalData['ufCrm53_1745196310080'] : (isset($goal['targetRetirementAge']) && !empty($goal['targetRetirementAge']) ? $goal['targetRetirementAge'] : '');
                        $yearsToSave = !empty($fullGoalData['ufCrm53_1746406732']) ? $fullGoalData['ufCrm53_1746406732'] : (isset($goal['yearsToSave']) && !empty($goal['yearsToSave']) ? $goal['yearsToSave'] : '');
                        $targetLifeExpectancy = !empty($fullGoalData['ufCrm53_1760433565002']) ? $fullGoalData['ufCrm53_1760433565002'] : (isset($goal['targetLifeExpectancy']) && !empty($goal['targetLifeExpectancy']) ? $goal['targetLifeExpectancy'] : '');
                        $targetRetirementExpenses = !empty($fullGoalData['ufCrm53_1752034580928']) ? $fullGoalData['ufCrm53_1752034580928'] : (isset($goal['targetRetirementExpenses']) && !empty($goal['targetRetirementExpenses']) ? $goal['targetRetirementExpenses'] : '');
                        $currentSalaryIncrement = !empty($fullGoalData['ufCrm53_1752034599918']) ? $fullGoalData['ufCrm53_1752034599918'] : (isset($goal['currentSalaryIncrement']) && !empty($goal['currentSalaryIncrement']) ? $goal['currentSalaryIncrement'] : '');
                        $gratuity = !empty($fullGoalData['ufCrm53_1752034638581']) ? $fullGoalData['ufCrm53_1752034638581'] : (isset($goal['gratuity']) && !empty($goal['gratuity']) ? $goal['gratuity'] : '');
                        $pensionMonthly = !empty($fullGoalData['ufCrm53_1752034645478']) ? $fullGoalData['ufCrm53_1752034645478'] : (isset($goal['pensionMonthly']) && !empty($goal['pensionMonthly']) ? $goal['pensionMonthly'] : '');
                        $targetAge = !empty($fullGoalData['ufCrm53_1745196310080']) ? $fullGoalData['ufCrm53_1745196310080'] : (isset($goal['targetAge']) && !empty($goal['targetAge']) ? $goal['targetAge'] : '');
                        $currentCost = !empty($fullGoalData['ufCrm53_1745196330028']) ? $fullGoalData['ufCrm53_1745196330028'] : (isset($goal['currentCost']) && !empty($goal['currentCost']) ? $goal['currentCost'] : '');
                        $inflationRate = !empty($fullGoalData['ufCrm53_1746406759']) ? $fullGoalData['ufCrm53_1746406759'] : (isset($goal['inflationRate']) && !empty($goal['inflationRate']) ? $goal['inflationRate'] : '');
                        $availableFunds = !empty($fullGoalData['ufCrm53_1746406818']) ? $fullGoalData['ufCrm53_1746406818'] : (isset($goal['availableFunds']) && !empty($goal['availableFunds']) ? $goal['availableFunds'] : '');
                        $monthlyAvailableSavings = !empty($fullGoalData['ufCrm53_1746406886']) ? $fullGoalData['ufCrm53_1746406886'] : (isset($goal['monthlyAvailableSavings']) && !empty($goal['monthlyAvailableSavings']) ? $goal['monthlyAvailableSavings'] : '');
                        $investmentReturnRate = !empty($fullGoalData['ufCrm53_1746406908']) ? $fullGoalData['ufCrm53_1746406908'] : (isset($goal['investmentReturnRate']) && !empty($goal['investmentReturnRate']) ? $goal['investmentReturnRate'] : '');
                        $educationInflationRate = !empty($fullGoalData['ufCrm53_1746406759']) ? $fullGoalData['ufCrm53_1746406759'] : (isset($goal['educationInflationRate']) && !empty($goal['educationInflationRate']) ? $goal['educationInflationRate'] : '');
                        $futureValue = !empty($fullGoalData['ufCrm53_1746583264316']) ? $fullGoalData['ufCrm53_1746583264316'] : (isset($goal['futureValue']) && !empty($goal['futureValue']) ? $goal['futureValue'] : '');
                        $futureValueAvailableFunds = !empty($fullGoalData['ufCrm53_1746406818']) ? $fullGoalData['ufCrm53_1746406818'] : (isset($goal['futureValueAvailableFunds']) && !empty($goal['futureValueAvailableFunds']) ? $goal['futureValueAvailableFunds'] : '');
                        $futureValueMonthlyAvailableSavings = !empty($fullGoalData['ufCrm53_1746407032']) ? $fullGoalData['ufCrm53_1746407032'] : (isset($goal['futureValueMonthlyAvailableSavings']) && !empty($goal['futureValueMonthlyAvailableSavings']) ? $goal['futureValueMonthlyAvailableSavings'] : '');
                        $shortfallSurplus = !empty($fullGoalData['ufCrm53_1746406951']) ? $fullGoalData['ufCrm53_1746406951'] : (isset($goal['shortfallSurplus']) && !empty($goal['shortfallSurplus']) ? $goal['shortfallSurplus'] : '');
                        $expectedReturn = !empty($fullGoalData['ufCrm53_1746406970']) ? $fullGoalData['ufCrm53_1746406970'] : (isset($goal['expectedReturn']) && !empty($goal['expectedReturn']) ? $goal['expectedReturn'] : '');
                        $lumpSumRequired = !empty($fullGoalData['ufCrm53_1746406992']) ? $fullGoalData['ufCrm53_1746406992'] : (isset($goal['lumpSumRequired']) && !empty($goal['lumpSumRequired']) ? $goal['lumpSumRequired'] : '');
                        $annualSavingsNeeded = !empty($fullGoalData['ufCrm53_1746407006']) ? $fullGoalData['ufCrm53_1746407006'] : (isset($goal['annualSavingsNeeded']) && !empty($goal['annualSavingsNeeded']) ? $goal['annualSavingsNeeded'] : '');
                        $monthlySavingsNeeded = !empty($fullGoalData['ufCrm53_1746407019']) ? $fullGoalData['ufCrm53_1746407019'] : (isset($goal['monthlySavingsNeeded']) && !empty($goal['monthlySavingsNeeded']) ? $goal['monthlySavingsNeeded'] : '');
                        $futureValueAccumulated = !empty($fullGoalData['ufCrm53_1746407032']) ? $fullGoalData['ufCrm53_1746407032'] : (isset($goal['futureValueAccumulated']) && !empty($goal['futureValueAccumulated']) ? $goal['futureValueAccumulated'] : '');
                        $finalShortfallSurplus = !empty($fullGoalData['ufCrm53_1746437622016']) ? $fullGoalData['ufCrm53_1746437622016'] : (isset($goal['finalShortfallSurplus']) && !empty($goal['finalShortfallSurplus']) ? $goal['finalShortfallSurplus'] : '');
                        $amountNeededAtAgeOfEntryToTertiaryEducation = !empty($fullGoalData['ufCrm53_1746608484861']) ? $fullGoalData['ufCrm53_1746608484861'] : (isset($goal['amountNeededAtAgeOfEntryToTertiaryEducation']) && !empty($goal['amountNeededAtAgeOfEntryToTertiaryEducation']) ? $goal['amountNeededAtAgeOfEntryToTertiaryEducation'] : '');

                        // Prepare data for financial goal detail creation using fetched data
                        $goalDetailData = [
                            'entityTypeId' => 1044,
                            'fields' => [
                                'categoryId' => 157,
                                'ufCrm51_1743695512118' => $snapshotParentId,
                                'title' => $goalTitle,
                                'ufCrm51_1744107137' => $goalOpportunity,

                                // Goal Type
                                'ufCrm51_1763687935023' => $goalType,
                                'ufCrm51_1764317960530' => $otherGoals,
                                
                                // Education Planning - Basic Details
                                'ufCrm51_1763687905032' => $selectChild,
                                'ufCrm51_1763688000959' => $nameOfChild,
                                'ufCrm51_1763694170723' => $levelOfEducation,
                                'ufCrm51_1763688025222' => $entryAge,
                                'ufCrm51_1763688047391' => $currentAgeOfChild,
                                'ufCrm51_1763688066644' => $noOfYearsToTertiaryEducation,
                                'ufCrm51_1763688090658' => $planningFor,
                                
                                // Education Planning - Education Details
                                'ufCrm51_1763689011454' => $livingExpenses,
                                'ufCrm51_1763689031191' => $travelTransportExpenses,
                                'ufCrm51_1763689089121' => $necessities,
                                'ufCrm51_1763689098589' => $otherExpenses,
                                
                                // Retirement Planning - Basic Details
                                'ufCrm51_1763688201487' => $priority,
                                'ufCrm51_1763688263342' => $currentAge,
                                'ufCrm51_1763688290348' => $targetRetirementAge,
                                'ufCrm51_1763688326835' => $yearsToSave,
                                'ufCrm51_1763688347725' => $targetLifeExpectancy,
                                
                                // Retirement Planning - Retirement Planning
                                'ufCrm51_1763689140236' => $targetRetirementExpenses,
                                'ufCrm51_1763689161155' => $currentSalaryIncrement,
                                'ufCrm51_1763689177778' => $gratuity,
                                'ufCrm51_1763689188951' => $pensionMonthly,
                                
                                // General Saving/Hajj/Others/Property/Vehicle/Wedding/Cash Reserve - Basic Details
                                'ufCrm51_1763688201487' => $priority,
                                'ufCrm51_1763688263342' => $currentAge,
                                'ufCrm51_1763688747953' => $targetAge,
                                'ufCrm51_1763688326835' => $yearsToSave,
                                
                                // Financial Information (All Goal Types)
                                'ufCrm51_1763689482060' => $currentCost,
                                'ufCrm51_1763617717047' => $inflationRate,
                                'ufCrm51_1763689547818' => $availableFunds,
                                'ufCrm51_1763689578457' => $monthlyAvailableSavings,
                                'ufCrm51_1763689603348' => $investmentReturnRate,
                                'ufCrm51_1763689624312' => $educationInflationRate,
                                
                                // Results & Projections
                                'ufCrm51_1763689767601' => $futureValue,
                                'ufCrm51_1763689690242' => $futureValueAvailableFunds,
                                'ufCrm51_1763689716695' => $futureValueMonthlyAvailableSavings,
                                'ufCrm51_1763689729437' => $shortfallSurplus,
                                'ufCrm51_1763689741852' => $expectedReturn,
                                'ufCrm51_1763689757263' => $lumpSumRequired,
                                'ufCrm51_1763689769364' => $annualSavingsNeeded,
                                'ufCrm51_1763689781604' => $monthlySavingsNeeded,
                                'ufCrm51_1763689794920' => $futureValueAccumulated,
                                'ufCrm51_1763689810821' => $finalShortfallSurplus,
                                'ufCrm51_1763689831896' => $amountNeededAtAgeOfEntryToTertiaryEducation
                            ]
                        ];
                                
                                // Initialize cURL session for creating financial goal detail
                                $goalCh = curl_init();
                                
                                // Set cURL options
                                curl_setopt($goalCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.add");
                                curl_setopt($goalCh, CURLOPT_RETURNTRANSFER, true);
                                curl_setopt($goalCh, CURLOPT_POST, true);
                                curl_setopt($goalCh, CURLOPT_POSTFIELDS, http_build_query($goalDetailData));
                                curl_setopt($goalCh, CURLOPT_SSL_VERIFYPEER, false);
                                curl_setopt($goalCh, CURLOPT_TIMEOUT, 30);
                                
                                // Execute cURL request
                                $goalResponse = curl_exec($goalCh);
                                $goalHttpCode = curl_getinfo($goalCh, CURLINFO_HTTP_CODE);
                                
                                // Close cURL session
                                curl_close($goalCh);
                                
                                // Process financial goal detail creation response
                                $goalData = json_decode($goalResponse, true);
                                if ($goalHttpCode >= 200 && $goalHttpCode < 300 && json_last_error() === JSON_ERROR_NONE && isset($goalData['result'])) {
                                    $financialGoalDetails[] = [
                                        'title' => $goalTitle,
                                        'opportunity' => $goalOpportunity,
                                        'created' => true,
                                        'id' => $goalData['result']
                                    ];
                                } else {
                                    $financialGoalDetails[] = [
                                        'title' => $goalTitle,
                                        'opportunity' => $goalOpportunity,
                                        'created' => false,
                                        'error' => 'Failed to create financial goal detail record',
                                        'response' => $goalResponse
                                    ];
                                    // Log the error for debugging
                                    error_log('Financial goal detail creation failed: ' . $goalResponse);
                                }
                            }
                            
                            $result['financial_goal_details'] = $financialGoalDetails;
                            $result['financial_goal_details_count'] = count($financialGoalDetails);
                        }

                        // Create snapshot detail - wealth protection for each protection item
                        if (!empty($snapshotParentId) && isset($mainData['wealthProtection']) && is_array($mainData['wealthProtection'])) {
                            $wealthProtectionDetails = [];

                            foreach ($mainData['wealthProtection'] as $protection) {
                                // Fetch full wealth protection data from original Bitrix24 record if ID exists
                                $protectionId = isset($protection['id']) ? $protection['id'] : null;
                                $fullProtectionData = [];

                                if (!empty($protectionId)) {
                                    // Initialize cURL session for fetching protection data
                                    $fetchProtectionCh = curl_init();

                                    // Prepare request to get full protection data
                                    $fetchProtectionParams = [
                                        'entityTypeId' => 1066,
                                        'id' => $protectionId
                                    ];

                                    // Set cURL options to fetch protection
                                    curl_setopt($fetchProtectionCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.get?" . http_build_query($fetchProtectionParams));
                                    curl_setopt($fetchProtectionCh, CURLOPT_RETURNTRANSFER, true);
                                    curl_setopt($fetchProtectionCh, CURLOPT_SSL_VERIFYPEER, false);
                                    curl_setopt($fetchProtectionCh, CURLOPT_TIMEOUT, 30);

                                    // Execute cURL request
                                    $fetchProtectionResponse = curl_exec($fetchProtectionCh);
                                    $fetchProtectionHttpCode = curl_getinfo($fetchProtectionCh, CURLINFO_HTTP_CODE);

                                    // Close cURL session
                                    curl_close($fetchProtectionCh);

                                    // Process fetched protection data
                                    if ($fetchProtectionHttpCode >= 200 && $fetchProtectionHttpCode < 300) {
                                        $fetchedProtectionData = json_decode($fetchProtectionResponse, true);
                                        if (json_last_error() === JSON_ERROR_NONE && isset($fetchedProtectionData['result']['item'])) {
                                            $fullProtectionData = $fetchedProtectionData['result']['item'];
                                        }
                                    }
                                }

                                // Get protection title from fetched data or fallback to MLPGet data
                                $protectionTitle = !empty($fullProtectionData['title']) ? $fullProtectionData['title'] :
                                                  (isset($protection['title']) && !empty($protection['title']) ? $protection['title'] : "Wealth Protection");

                                // Get protection opportunity from fetched data or fallback to MLPGet data
                                $protectionOpportunity = !empty($fullProtectionData['opportunity']) ? (float)$fullProtectionData['opportunity'] :
                                                        (isset($protection['opportunity']) ? (float)$protection['opportunity'] : 0);

                                // Extract wealth protection fields
                                $insuranceProvider = !empty($fullProtectionData['ufCrm59_1752543330507']) ? $fullProtectionData['ufCrm59_1752543330507'] : (isset($protection['insuranceProvider']) && !empty($protection['insuranceProvider']) ? $protection['insuranceProvider'] : '');
                                $policyOwner = !empty($fullProtectionData['ufCrm59_1752543341346']) ? $fullProtectionData['ufCrm59_1752543341346'] : (isset($protection['policyOwner']) && !empty($protection['policyOwner']) ? $protection['policyOwner'] : '');
                                $insured = !empty($fullProtectionData['ufCrm59_1752543352886']) ? $fullProtectionData['ufCrm59_1752543352886'] : (isset($protection['insured']) && !empty($protection['insured']) ? $protection['insured'] : '');
                                $planName = !empty($fullProtectionData['ufCrm59_1752543365992']) ? $fullProtectionData['ufCrm59_1752543365992'] : (isset($protection['planName']) && !empty($protection['planName']) ? $protection['planName'] : '');
                                $planType = !empty($fullProtectionData['ufCrm59_1752543379885']) ? $fullProtectionData['ufCrm59_1752543379885'] : (isset($protection['planType']) && !empty($protection['planType']) ? $protection['planType'] : '');
                                $policyNo = !empty($fullProtectionData['ufCrm59_1752543701188']) ? $fullProtectionData['ufCrm59_1752543701188'] : (isset($protection['policyNo']) && !empty($protection['policyNo']) ? $protection['policyNo'] : '');
                                $effectiveDate = !empty($fullProtectionData['ufCrm59_1752543712024']) ? $fullProtectionData['ufCrm59_1752543712024'] : (isset($protection['effectiveDate']) && !empty($protection['effectiveDate']) ? $protection['effectiveDate'] : '');
                                $maturityDate = !empty($fullProtectionData['ufCrm59_1752543722967']) ? $fullProtectionData['ufCrm59_1752543722967'] : (isset($protection['maturityDate']) && !empty($protection['maturityDate']) ? $protection['maturityDate'] : '');
                                $fundName = !empty($fullProtectionData['ufCrm59_1752543764740']) ? $fullProtectionData['ufCrm59_1752543764740'] : (isset($protection['fundName']) && !empty($protection['fundName']) ? $protection['fundName'] : '');
                                $currentCashValue = !empty($fullProtectionData['ufCrm59_1752543777596']) ? $fullProtectionData['ufCrm59_1752543777596'] : (isset($protection['currentCashValue']) && !empty($protection['currentCashValue']) ? $protection['currentCashValue'] : '');
                                $maturityBenefit = !empty($fullProtectionData['ufCrm59_1752543787306']) ? $fullProtectionData['ufCrm59_1752543787306'] : (isset($protection['maturityBenefit']) && !empty($protection['maturityBenefit']) ? $protection['maturityBenefit'] : '');
                                $lastPaymentDate = !empty($fullProtectionData['ufCrm59_1752543797994']) ? $fullProtectionData['ufCrm59_1752543797994'] : (isset($protection['lastPaymentDate']) && !empty($protection['lastPaymentDate']) ? $protection['lastPaymentDate'] : '');
                                $paymentMode = !empty($fullProtectionData['ufCrm59_1752543808625']) ? $fullProtectionData['ufCrm59_1752543808625'] : (isset($protection['paymentMode']) && !empty($protection['paymentMode']) ? $protection['paymentMode'] : '');
                                $paymentMethod = !empty($fullProtectionData['ufCrm59_1752543822089']) ? $fullProtectionData['ufCrm59_1752543822089'] : (isset($protection['paymentMethod']) && !empty($protection['paymentMethod']) ? $protection['paymentMethod'] : '');
                                $actualPayment = !empty($fullProtectionData['ufCrm59_1752543831009']) ? $fullProtectionData['ufCrm59_1752543831009'] : (isset($protection['actualPayment']) && !empty($protection['actualPayment']) ? $protection['actualPayment'] : '');
                                $annualPremium = !empty($fullProtectionData['ufCrm59_1752543850108']) ? $fullProtectionData['ufCrm59_1752543850108'] : (isset($protection['annualPremium']) && !empty($protection['annualPremium']) ? $protection['annualPremium'] : '');
                                $beneficiary = !empty($fullProtectionData['ufCrm59_1752544326501']) ? $fullProtectionData['ufCrm59_1752544326501'] : (isset($protection['beneficiary']) && !empty($protection['beneficiary']) ? $protection['beneficiary'] : '');
                                $relationship = !empty($fullProtectionData['ufCrm59_1752544334814']) ? $fullProtectionData['ufCrm59_1752544334814'] : (isset($protection['relationship']) && !empty($protection['relationship']) ? $protection['relationship'] : '');
                                $specialClause = !empty($fullProtectionData['ufCrm59_1752544344767']) ? $fullProtectionData['ufCrm59_1752544344767'] : (isset($protection['specialClause']) && !empty($protection['specialClause']) ? $protection['specialClause'] : '');
                                $loading = !empty($fullProtectionData['ufCrm59_1752544379688']) ? $fullProtectionData['ufCrm59_1752544379688'] : (isset($protection['loading']) && !empty($protection['loading']) ? $protection['loading'] : '');
                                $exclusionClause = !empty($fullProtectionData['ufCrm59_1752544389890']) ? $fullProtectionData['ufCrm59_1752544389890'] : (isset($protection['exclusionClause']) && !empty($protection['exclusionClause']) ? $protection['exclusionClause'] : '');
                                $death = !empty($fullProtectionData['ufCrm59_1752544758876']) ? $fullProtectionData['ufCrm59_1752544758876'] : (isset($protection['death']) && !empty($protection['death']) ? $protection['death'] : '');
                                $tpd = !empty($fullProtectionData['ufCrm59_1752544768010']) ? $fullProtectionData['ufCrm59_1752544768010'] : (isset($protection['tpd']) && !empty($protection['tpd']) ? $protection['tpd'] : '');
                                $age = !empty($fullProtectionData['ufCrm59_1752544782256']) ? $fullProtectionData['ufCrm59_1752544782256'] : (isset($protection['age']) && !empty($protection['age']) ? $protection['age'] : '');
                                $criticalIllness = !empty($fullProtectionData['ufCrm59_1752544797529']) ? $fullProtectionData['ufCrm59_1752544797529'] : (isset($protection['criticalIllness']) && !empty($protection['criticalIllness']) ? $protection['criticalIllness'] : '');
                                $accelerated = !empty($fullProtectionData['ufCrm59_1752544855502']) ? $fullProtectionData['ufCrm59_1752544855502'] : (isset($protection['accelerated']) && !empty($protection['accelerated']) ? $protection['accelerated'] : '');
                                $ageLifeCoverage = !empty($fullProtectionData['PLACEHOLDER_AGE_LIFE_COVERAGE']) ? $fullProtectionData['PLACEHOLDER_AGE_LIFE_COVERAGE'] : (isset($protection['ageLifeCoverage']) && !empty($protection['ageLifeCoverage']) ? $protection['ageLifeCoverage'] : '');
                                $personalAccident = !empty($fullProtectionData['ufCrm59_1752558449595']) ? $fullProtectionData['ufCrm59_1752558449595'] : (isset($protection['personalAccident']) && !empty($protection['personalAccident']) ? $protection['personalAccident'] : '');
                                $medicalReimbursement = !empty($fullProtectionData['ufCrm59_1752558461000']) ? $fullProtectionData['ufCrm59_1752558461000'] : (isset($protection['medicalReimbursement']) && !empty($protection['medicalReimbursement']) ? $protection['medicalReimbursement'] : '');
                                $weeklyIndemnity = !empty($fullProtectionData['ufCrm59_1752558469036']) ? $fullProtectionData['ufCrm59_1752558469036'] : (isset($protection['weeklyIndemnity']) && !empty($protection['weeklyIndemnity']) ? $protection['weeklyIndemnity'] : '');
                                $agePersonalAccident = !empty($fullProtectionData['ufCrm59_1752558493327']) ? $fullProtectionData['ufCrm59_1752558493327'] : (isset($protection['agePersonalAccident']) && !empty($protection['agePersonalAccident']) ? $protection['agePersonalAccident'] : '');
                                $planNameHospitalization = !empty($fullProtectionData['ufCrm59_1752558505225']) ? $fullProtectionData['ufCrm59_1752558505225'] : (isset($protection['planNameHospitalization']) && !empty($protection['planNameHospitalization']) ? $protection['planNameHospitalization'] : '');
                                $roomAndBoard = !empty($fullProtectionData['ufCrm59_1752558513360']) ? $fullProtectionData['ufCrm59_1752558513360'] : (isset($protection['roomAndBoard']) && !empty($protection['roomAndBoard']) ? $protection['roomAndBoard'] : '');
                                $annualLimit = !empty($fullProtectionData['ufCrm59_1752558522283']) ? $fullProtectionData['ufCrm59_1752558522283'] : (isset($protection['annualLimit']) && !empty($protection['annualLimit']) ? $protection['annualLimit'] : '');
                                $lifetimeLimit = !empty($fullProtectionData['ufCrm59_1752558533006']) ? $fullProtectionData['ufCrm59_1752558533006'] : (isset($protection['lifetimeLimit']) && !empty($protection['lifetimeLimit']) ? $protection['lifetimeLimit'] : '');
                                $deductible = !empty($fullProtectionData['ufCrm59_1752558542692']) ? $fullProtectionData['ufCrm59_1752558542692'] : (isset($protection['deductible']) && !empty($protection['deductible']) ? $protection['deductible'] : '');
                                $deductibleRemarks = !empty($fullProtectionData['ufCrm59_1752558553118']) ? $fullProtectionData['ufCrm59_1752558553118'] : (isset($protection['deductibleRemarks']) && !empty($protection['deductibleRemarks']) ? $protection['deductibleRemarks'] : '');
                                $ageHospitalization = !empty($fullProtectionData['ufCrm59_1752558559184']) ? $fullProtectionData['ufCrm59_1752558559184'] : (isset($protection['ageHospitalization']) && !empty($protection['ageHospitalization']) ? $protection['ageHospitalization'] : '');
                                $remarksHospitalization = !empty($fullProtectionData['ufCrm59_1752558568265']) ? $fullProtectionData['ufCrm59_1752558568265'] : (isset($protection['remarksHospitalization']) && !empty($protection['remarksHospitalization']) ? $protection['remarksHospitalization'] : '');
                                $waiverOfPremium = !empty($fullProtectionData['ufCrm59_1752558580087']) ? $fullProtectionData['ufCrm59_1752558580087'] : (isset($protection['waiverOfPremium']) && !empty($protection['waiverOfPremium']) ? $protection['waiverOfPremium'] : '');
                                $ageWaiver = !empty($fullProtectionData['ufCrm59_1752558592852']) ? $fullProtectionData['ufCrm59_1752558592852'] : (isset($protection['ageWaiver']) && !empty($protection['ageWaiver']) ? $protection['ageWaiver'] : '');
                                $parentWaiverOfPremium = !empty($fullProtectionData['ufCrm59_1752558602687']) ? $fullProtectionData['ufCrm59_1752558602687'] : (isset($protection['parentWaiverOfPremium']) && !empty($protection['parentWaiverOfPremium']) ? $protection['parentWaiverOfPremium'] : '');
                                $ageParentWaiver = !empty($fullProtectionData['ufCrm59_1752558615960']) ? $fullProtectionData['ufCrm59_1752558615960'] : (isset($protection['ageParentWaiver']) && !empty($protection['ageParentWaiver']) ? $protection['ageParentWaiver'] : '');
                                $otherRider = !empty($fullProtectionData['ufCrm51_1763691893323']) ? $fullProtectionData['ufCrm51_1763691893323'] : (isset($protection['otherRider']) && !empty($protection['otherRider']) ? $protection['otherRider'] : '');

                                // Prepare data for wealth protection detail creation using fetched data
                                $protectionDetailData = [
                                    'entityTypeId' => 1044,
                                    'fields' => [
                                        'categoryId' => 159,
                                        'ufCrm51_1743695512118' => $snapshotParentId,
                                        'title' => $protectionTitle,
                                        'ufCrm51_1744107137' => $protectionOpportunity,

                                        // Policy Details
                                        'ufCrm51_1763690315181' => $insuranceProvider,
                                        'ufCrm51_1763690326853' => $policyOwner,
                                        'ufCrm51_1763690333520' => $insured,
                                        'ufCrm51_1763690341623' => $planName,
                                        'ufCrm51_1763690352006' => $planType,
                                        'ufCrm51_1763690365349' => $policyNo,
                                        'ufCrm51_1763690382638' => $effectiveDate,
                                        'ufCrm51_1763539480963' => $maturityDate,
                                        
                                        // Investment Information
                                        'ufCrm51_1763690424857' => $fundName,
                                        'ufCrm51_1763690440162' => $currentCashValue,
                                        'ufCrm51_1763690467517' => $maturityBenefit,
                                        
                                        // Payment Information
                                        'ufCrm51_1763690552808' => $lastPaymentDate,
                                        'ufCrm51_1763690561155' => $paymentMode,
                                        'ufCrm51_1763690571328' => $paymentMethod,
                                        'ufCrm51_1763690581732' => $actualPayment,
                                        'ufCrm51_1763690593551' => $annualPremium,
                                        
                                        // Nomination
                                        'ufCrm51_1763691205323' => $beneficiary,
                                        'ufCrm51_1763691234490' => $relationship,
                                        'ufCrm51_1763691244010' => $specialClause,
                                        'ufCrm51_1763691253578' => $loading,
                                        'ufCrm51_1763691263726' => $exclusionClause,
                                        
                                        // Life Coverage
                                        'ufCrm51_1763691284115' => $death,
                                        'ufCrm51_1763691301991' => $tpd,
                                        'ufCrm51_1763691312406' => $age,
                                        'ufCrm51_1763691335622' => $criticalIllness,
                                        'ufCrm51_1763691349375' => $accelerated,
                                        'ufCrm51_1763691312406' => $age,
                                        
                                        // Personal Accident Coverage
                                        'ufCrm51_1763691590765' => $personalAccident,
                                        'ufCrm51_1763691610884' => $medicalReimbursement,
                                        'ufCrm51_1763691631285' => $weeklyIndemnity,
                                        'ufCrm51_1763691312406' => $agePersonalAccident,
                                        
                                        // Hospitalization
                                        'ufCrm51_1763691725462' => $planNameHospitalization,
                                        'ufCrm51_1763691737115' => $roomAndBoard,
                                        'ufCrm51_1763691748642' => $annualLimit,
                                        'ufCrm51_1763691761156' => $lifetimeLimit,
                                        'ufCrm51_1763691781672' => $deductible,
                                        'ufCrm51_1763691796531' => $deductibleRemarks,
                                        'ufCrm51_1763691312406' => $ageHospitalization,
                                        'ufCrm51_1763539409236' => $remarksHospitalization,
                                        
                                        // Add-On Rider
                                        'ufCrm51_1763691826094' => $waiverOfPremium,
                                        'ufCrm51_1763691312406' => $ageWaiver,
                                        'ufCrm51_1763691885782' => $parentWaiverOfPremium,
                                        'ufCrm51_1763691312406' => $ageParentWaiver,
                                        'ufCrm51_1763691893323' => $otherRider
                                    ]
                                ];
                                
                                // Initialize cURL session for creating wealth protection detail
                                $protectionCh = curl_init();
                                
                                // Set cURL options
                                curl_setopt($protectionCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.add");
                                curl_setopt($protectionCh, CURLOPT_RETURNTRANSFER, true);
                                curl_setopt($protectionCh, CURLOPT_POST, true);
                                curl_setopt($protectionCh, CURLOPT_POSTFIELDS, http_build_query($protectionDetailData));
                                curl_setopt($protectionCh, CURLOPT_SSL_VERIFYPEER, false);
                                curl_setopt($protectionCh, CURLOPT_TIMEOUT, 30);
                                
                                // Execute cURL request
                                $protectionResponse = curl_exec($protectionCh);
                                $protectionHttpCode = curl_getinfo($protectionCh, CURLINFO_HTTP_CODE);
                                
                                // Close cURL session
                                curl_close($protectionCh);
                                
                                // Process wealth protection detail creation response
                                $protectionData = json_decode($protectionResponse, true);
                                if ($protectionHttpCode >= 200 && $protectionHttpCode < 300 && json_last_error() === JSON_ERROR_NONE && isset($protectionData['result'])) {
                                    $wealthProtectionDetails[] = [
                                        'title' => $protectionTitle,
                                        'opportunity' => $protectionOpportunity,
                                        'created' => true,
                                        'id' => $protectionData['result']
                                    ];
                                } else {
                                    $wealthProtectionDetails[] = [
                                        'title' => $protectionTitle,
                                        'opportunity' => $protectionOpportunity,
                                        'created' => false,
                                        'error' => 'Failed to create wealth protection detail record',
                                        'response' => $protectionResponse
                                    ];
                                    // Log the error for debugging
                                    error_log('Wealth protection detail creation failed: ' . $protectionResponse);
                                }
                            }
                            
                            $result['wealth_protection_details'] = $wealthProtectionDetails;
                            $result['wealth_protection_details_count'] = count($wealthProtectionDetails);
                        }

                        // Create snapshot detail - wealth transfer for each transfer item
                        if (!empty($snapshotParentId) && isset($mainData['wealthTransfer']) && is_array($mainData['wealthTransfer'])) {
                            $wealthTransferDetails = [];

                            foreach ($mainData['wealthTransfer'] as $transfer) {
                                // Fetch full wealth transfer data from original Bitrix24 record if ID exists
                                $transferId = isset($transfer['id']) ? $transfer['id'] : null;
                                $fullTransferData = [];

                                if (!empty($transferId)) {
                                    // Initialize cURL session for fetching transfer data
                                    $fetchTransferCh = curl_init();

                                    // Prepare request to get full transfer data
                                    // Note: Wealth Transfer entityTypeId may need to be confirmed
                                    $fetchTransferParams = [
                                        'entityTypeId' => 1066, // Adjust this if needed
                                        'id' => $transferId
                                    ];

                                    // Set cURL options to fetch transfer
                                    curl_setopt($fetchTransferCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.get?" . http_build_query($fetchTransferParams));
                                    curl_setopt($fetchTransferCh, CURLOPT_RETURNTRANSFER, true);
                                    curl_setopt($fetchTransferCh, CURLOPT_SSL_VERIFYPEER, false);
                                    curl_setopt($fetchTransferCh, CURLOPT_TIMEOUT, 30);

                                    // Execute cURL request
                                    $fetchTransferResponse = curl_exec($fetchTransferCh);
                                    $fetchTransferHttpCode = curl_getinfo($fetchTransferCh, CURLINFO_HTTP_CODE);

                                    // Close cURL session
                                    curl_close($fetchTransferCh);

                                    // Process fetched transfer data
                                    if ($fetchTransferHttpCode >= 200 && $fetchTransferHttpCode < 300) {
                                        $fetchedTransferData = json_decode($fetchTransferResponse, true);
                                        if (json_last_error() === JSON_ERROR_NONE && isset($fetchedTransferData['result']['item'])) {
                                            $fullTransferData = $fetchedTransferData['result']['item'];
                                        }
                                    }
                                }

                                // Get transfer title from fetched data or fallback to MLPGet data
                                $transferTitle = !empty($fullTransferData['title']) ? $fullTransferData['title'] :
                                                (isset($transfer['title']) && !empty($transfer['title']) ? $transfer['title'] : "Wealth Transfer");

                                // Get transfer opportunity from fetched data or fallback to MLPGet data
                                $transferOpportunity = !empty($fullTransferData['opportunity']) ? (float)$fullTransferData['opportunity'] :
                                                      (isset($transfer['opportunity']) ? (float)$transfer['opportunity'] : 0);

                                // Extract wealth transfer fields
                                $writtenAWasiatWillBefore = !empty($fullTransferData['ufCrm59_1753339530748']) ? $fullTransferData['ufCrm59_1753339530748'] : (isset($transfer['writtenAWasiatWillBefore']) && !empty($transfer['writtenAWasiatWillBefore']) ? $transfer['writtenAWasiatWillBefore'] : '');
                                $ifYesPleaseStateWhichCountry = !empty($fullTransferData['ufCrm59_1753339557081']) ? $fullTransferData['ufCrm59_1753339557081'] : (isset($transfer['ifYesPleaseStateWhichCountry']) && !empty($transfer['ifYesPleaseStateWhichCountry']) ? $transfer['ifYesPleaseStateWhichCountry'] : '');
                                $pleaseStateNoOfYearsNeededToCompleteTransfer = !empty($fullTransferData['ufCrm59_1753339569479']) ? $fullTransferData['ufCrm59_1753339569479'] : (isset($transfer['pleaseStateNoOfYearsNeededToCompleteTransfer']) && !empty($transfer['pleaseStateNoOfYearsNeededToCompleteTransfer']) ? $transfer['pleaseStateNoOfYearsNeededToCompleteTransfer'] : '');
                                $yearDrawn = !empty($fullTransferData['ufCrm59_1753339581506']) ? $fullTransferData['ufCrm59_1753339581506'] : (isset($transfer['yearDrawn']) && !empty($transfer['yearDrawn']) ? $transfer['yearDrawn'] : '');
                                $yearLastReviewed = !empty($fullTransferData['ufCrm59_1753339592386']) ? $fullTransferData['ufCrm59_1753339592386'] : (isset($transfer['yearLastReviewed']) && !empty($transfer['yearLastReviewed']) ? $transfer['yearLastReviewed'] : '');
                                $reviewedWillInLast2Years = !empty($fullTransferData['ufCrm59_1753339601059']) ? $fullTransferData['ufCrm59_1753339601059'] : (isset($transfer['reviewedWillInLast2Years']) && !empty($transfer['reviewedWillInLast2Years']) ? $transfer['reviewedWillInLast2Years'] : '');
                                $employeeProvidentFund = !empty($fullTransferData['ufCrm59_1753339616458']) ? $fullTransferData['ufCrm59_1753339616458'] : (isset($transfer['employeeProvidentFund']) && !empty($transfer['employeeProvidentFund']) ? $transfer['employeeProvidentFund'] : '');
                                $insurancePolicyFSA2013IFSA2013 = !empty($fullTransferData['ufCrm59_1753339634595']) ? $fullTransferData['ufCrm59_1753339634595'] : (isset($transfer['insurancePolicyFSA2013IFSA2013']) && !empty($transfer['insurancePolicyFSA2013IFSA2013']) ? $transfer['insurancePolicyFSA2013IFSA2013'] : '');
                                $hibahYourTakafulCertificates = !empty($fullTransferData['ufCrm59_1753339924619']) ? $fullTransferData['ufCrm59_1753339924619'] : (isset($transfer['hibahYourTakafulCertificates']) && !empty($transfer['hibahYourTakafulCertificates']) ? $transfer['hibahYourTakafulCertificates'] : '');
                                $sufficientFundingForYourEstateAdministrativeFees = !empty($fullTransferData['ufCrm59_1753339943609']) ? $fullTransferData['ufCrm59_1753339943609'] : (isset($transfer['sufficientFundingForYourEstateAdministrativeFees']) && !empty($transfer['sufficientFundingForYourEstateAdministrativeFees']) ? $transfer['sufficientFundingForYourEstateAdministrativeFees'] : '');
                                $doYourFamilyMembersKnowWhereToLocateYourWasiatWill = !empty($fullTransferData['ufCrm59_1753339955986']) ? $fullTransferData['ufCrm59_1753339955986'] : (isset($transfer['doYourFamilyMembersKnowWhereToLocateYourWasiatWill']) && !empty($transfer['doYourFamilyMembersKnowWhereToLocateYourWasiatWill']) ? $transfer['doYourFamilyMembersKnowWhereToLocateYourWasiatWill'] : '');
                                $setUpAnyTrustToEnsureYourChildrenAreWellTakingCare = !empty($fullTransferData['ufCrm59_1753339965761']) ? $fullTransferData['ufCrm59_1753339965761'] : (isset($transfer['setUpAnyTrustToEnsureYourChildrenAreWellTakingCare']) && !empty($transfer['setUpAnyTrustToEnsureYourChildrenAreWellTakingCare']) ? $transfer['setUpAnyTrustToEnsureYourChildrenAreWellTakingCare'] : '');
                                $doYourFamilyMembersKnowWhereToLocateYourFinancialRecords = !empty($fullTransferData['ufCrm59_1753339977886']) ? $fullTransferData['ufCrm59_1753339977886'] : (isset($transfer['doYourFamilyMembersKnowWhereToLocateYourFinancialRecords']) && !empty($transfer['doYourFamilyMembersKnowWhereToLocateYourFinancialRecords']) ? $transfer['doYourFamilyMembersKnowWhereToLocateYourFinancialRecords'] : '');
                                $doYouHaveSuccessionPlanForYourBusiness = !empty($fullTransferData['ufCrm59_1753339989721']) ? $fullTransferData['ufCrm59_1753339989721'] : (isset($transfer['doYouHaveSuccessionPlanForYourBusiness']) && !empty($transfer['doYouHaveSuccessionPlanForYourBusiness']) ? $transfer['doYouHaveSuccessionPlanForYourBusiness'] : '');
                                $doYouHaveBuySellAgreementInPlace = !empty($fullTransferData['ufCrm59_1753340002621']) ? $fullTransferData['ufCrm59_1753340002621'] : (isset($transfer['doYouHaveBuySellAgreementInPlace']) && !empty($transfer['doYouHaveBuySellAgreementInPlace']) ? $transfer['doYouHaveBuySellAgreementInPlace'] : '');

                                // Prepare data for wealth transfer detail creation using fetched data
                                $transferDetailData = [
                                    'entityTypeId' => 1044,
                                    'fields' => [
                                        'categoryId' => 161,
                                        'ufCrm51_1743695512118' => $snapshotParentId,
                                        'title' => $transferTitle,
                                        'ufCrm51_1744107137' => $transferOpportunity,

                                        // Estate Planning
                                        'ufCrm51_1763693390383' => $writtenAWasiatWillBefore,
                                        'ufCrm51_1763693430229' => $ifYesPleaseStateWhichCountry,
                                        'ufCrm51_1763693502849' => $pleaseStateNoOfYearsNeededToCompleteTransfer,
                                        'ufCrm51_1763693516017' => $yearDrawn,
                                        'ufCrm51_1763693532698' => $yearLastReviewed,
                                        'ufCrm51_1763693548968' => $reviewedWillInLast2Years,
                                        
                                        // Named beneficiaries for below assets
                                        'ufCrm51_1763693752615' => $employeeProvidentFund,
                                        'ufCrm51_1763693774130' => $insurancePolicyFSA2013IFSA2013,
                                        'ufCrm51_1763693799495' => $hibahYourTakafulCertificates,
                                        
                                        // Estate Administration
                                        'ufCrm51_1763693864661' => $sufficientFundingForYourEstateAdministrativeFees,
                                        'ufCrm51_1763693898126' => $doYourFamilyMembersKnowWhereToLocateYourWasiatWill,
                                        'ufCrm51_1763693922049' => $setUpAnyTrustToEnsureYourChildrenAreWellTakingCare,
                                        'ufCrm51_1763693942528' => $doYourFamilyMembersKnowWhereToLocateYourFinancialRecords,
                                        
                                        // Business Planning
                                        'ufCrm51_1763694011897' => $doYouHaveSuccessionPlanForYourBusiness,
                                        'ufCrm51_1763694042174' => $doYouHaveBuySellAgreementInPlace
                                    ]
                                ];
                                
                                // Initialize cURL session for creating wealth transfer detail
                                $transferCh = curl_init();
                                
                                // Set cURL options
                                curl_setopt($transferCh, CURLOPT_URL, "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.add");
                                curl_setopt($transferCh, CURLOPT_RETURNTRANSFER, true);
                                curl_setopt($transferCh, CURLOPT_POST, true);
                                curl_setopt($transferCh, CURLOPT_POSTFIELDS, http_build_query($transferDetailData));
                                curl_setopt($transferCh, CURLOPT_SSL_VERIFYPEER, false);
                                curl_setopt($transferCh, CURLOPT_TIMEOUT, 30);
                                
                                // Execute cURL request
                                $transferResponse = curl_exec($transferCh);
                                $transferHttpCode = curl_getinfo($transferCh, CURLINFO_HTTP_CODE);
                                
                                // Close cURL session
                                curl_close($transferCh);
                                
                                // Process wealth transfer detail creation response
                                $transferData = json_decode($transferResponse, true);
                                if ($transferHttpCode >= 200 && $transferHttpCode < 300 && json_last_error() === JSON_ERROR_NONE && isset($transferData['result'])) {
                                    $wealthTransferDetails[] = [
                                        'title' => $transferTitle,
                                        'opportunity' => $transferOpportunity,
                                        'created' => true,
                                        'id' => $transferData['result']
                                    ];
                                } else {
                                    $wealthTransferDetails[] = [
                                        'title' => $transferTitle,
                                        'opportunity' => $transferOpportunity,
                                        'created' => false,
                                        'error' => 'Failed to create wealth transfer detail record',
                                        'response' => $transferResponse
                                    ];
                                    // Log the error for debugging
                                    error_log('Wealth transfer detail creation failed: ' . $transferResponse);
                                }
                            }
                            
                            $result['wealth_transfer_details'] = $wealthTransferDetails;
                            $result['wealth_transfer_details_count'] = count($wealthTransferDetails);
                        }

                    
                } else {
                    $result['snapshot_created'] = false;
                    $result['snapshot_error'] = 'Failed to create snapshot record';
                    $result['snapshot_response'] = $snapResponse;
                    // Log the error for debugging
                    error_log('Snapshot creation failed: ' . $snapResponse);
                }
            } else {
                $result['snapshot_created'] = false;
                $result['snapshot_error'] = 'Contact ID not found';
            }

            // DEBUG: Add cashflow category info if available
            if (isset($mainData['_debug_cashflow_categories'])) {
                $result['_debug_cashflow_categories'] = $mainData['_debug_cashflow_categories'];
            }

            // Return the simplified JSON response
            echo json_encode($result);
        } else {
            // Return the JSON response as is
            echo $response;
        }
    } else {
        // Response is not JSON, return it as a text value
        echo json_encode([
            'status' => 'success',
            'data' => $response
        ]);
    }
} else {
    // Request failed
    echo json_encode([
        'status' => 'error',
        'message' => 'Request failed with HTTP code: ' . $httpCode,
        'response' => $response
    ]);
}
?>