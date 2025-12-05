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

// Set content type to JSON
header('Content-Type: application/json');

// Get the snapshotId parameter from the request
$snapshotId = isset($_GET['snapshotId']) ? $_GET['snapshotId'] : '';

// Get the dryRun parameter (optional)
$dryRun = isset($_GET['dryRun']) && $_GET['dryRun'] === 'true';

// Validate that a snapshotId was provided
if (empty($snapshotId)) {
    echo json_encode([
        'status' => 'error',
        'message' => 'snapshotId parameter is required'
    ]);
    exit;
}

/**
 * Function to fetch snapshot parent data
 */
function getSnapshotParent($snapshotId) {
    $url = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.get";
    
    $params = [
        'entityTypeId' => 1044,
        'id' => $snapshotId
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url . '?' . http_build_query($params));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode >= 200 && $httpCode < 300) {
        $data = json_decode($response, true);
        if (json_last_error() === JSON_ERROR_NONE && isset($data['result']['item'])) {
            return [
                'success' => true,
                'data' => $data['result']['item']
            ];
        }
    }
    
    return [
        'success' => false,
        'error' => 'Failed to fetch snapshot parent',
        'response' => $response
    ];
}

/**
 * Function to fetch snapshot detail items (assets)
 */
function getSnapshotDetails($snapshotId, $categoryId) {
    $url = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.list";
    
    $postData = [
        'entityTypeId' => 1044,
        'filter' => [
            'categoryId' => $categoryId,
            'ufCrm51_1743695512118' => $snapshotId
        ]
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode >= 200 && $httpCode < 300) {
        $data = json_decode($response, true);
        if (json_last_error() === JSON_ERROR_NONE && isset($data['result']['items'])) {
            return [
                'success' => true,
                'data' => $data['result']['items']
            ];
        }
    }
    
    return [
        'success' => false,
        'error' => 'Failed to fetch snapshot details',
        'response' => $response
    ];
}

/**
 * Function to delete all existing assets for a contact
 * @param int $contactId - The contact ID
 * @param bool $dryRun - If true, only shows what would be deleted without actually deleting
 */
function deleteAllAssetsForContact($contactId, $dryRun = false) {
    // Step 1: Get all assets for this contact
    $listUrl = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.list";
    
    $listData = [
        'entityTypeId' => 152,
        'filter' => [
            'contactId' => $contactId
        ]
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $listUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($listData));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $deletedCount = 0;
    $errors = [];
    $assetsToDelete = [];
    
    if ($httpCode >= 200 && $httpCode < 300) {
        $data = json_decode($response, true);
        if (json_last_error() === JSON_ERROR_NONE && isset($data['result']['items'])) {
            $assets = $data['result']['items'];
            
            // If dry run, just collect the asset info without deleting
            if ($dryRun) {
                foreach ($assets as $asset) {
                    $assetsToDelete[] = [
                        'id' => $asset['id'],
                        'title' => isset($asset['title']) ? $asset['title'] : 'Untitled',
                        'opportunity' => isset($asset['opportunity']) ? $asset['opportunity'] : 0
                    ];
                }
                
                return [
                    'success' => true,
                    'dryRun' => true,
                    'assetsToDelete' => $assetsToDelete,
                    'wouldDeleteCount' => count($assetsToDelete),
                    'message' => 'DRY RUN: No assets were actually deleted. This shows what WOULD be deleted.'
                ];
            }
            
            // Step 2: Actually delete each asset (only if not dry run)
            foreach ($assets as $asset) {
                $assetId = $asset['id'];
                
                $deleteUrl = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.delete";
                
                $deleteData = [
                    'entityTypeId' => 152,
                    'id' => $assetId
                ];
                
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $deleteUrl);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($deleteData));
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_TIMEOUT, 30);
                
                $deleteResponse = curl_exec($ch);
                $deleteHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                
                if ($deleteHttpCode >= 200 && $deleteHttpCode < 300) {
                    $deletedCount++;
                } else {
                    $errors[] = [
                        'assetId' => $assetId,
                        'error' => 'Failed to delete',
                        'response' => $deleteResponse
                    ];
                }
            }
        }
    }
    
    return [
        'success' => true,
        'dryRun' => false,
        'deletedCount' => $deletedCount,
        'errors' => $errors
    ];
}

/**
 * Function to delete all existing liabilities for a contact
 * @param int $contactId - The contact ID
 * @param bool $dryRun - If true, only shows what would be deleted without actually deleting
 */
function deleteAllLiabilitiesForContact($contactId, $dryRun = false) {
    $listUrl = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.list";
    
    $listData = [
        'entityTypeId' => 1040,
        'filter' => [
            'contactId' => $contactId
        ]
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $listUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($listData));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $deletedCount = 0;
    $errors = [];
    $liabilitiesToDelete = [];
    
    if ($httpCode >= 200 && $httpCode < 300) {
        $data = json_decode($response, true);
        if (json_last_error() === JSON_ERROR_NONE && isset($data['result']['items'])) {
            $liabilities = $data['result']['items'];
            
            if ($dryRun) {
                foreach ($liabilities as $liability) {
                    $liabilitiesToDelete[] = [
                        'id' => $liability['id'],
                        'title' => isset($liability['title']) ? $liability['title'] : 'Untitled',
                        'opportunity' => isset($liability['opportunity']) ? $liability['opportunity'] : 0
                    ];
                }
                
                return [
                    'success' => true,
                    'dryRun' => true,
                    'liabilitiesToDelete' => $liabilitiesToDelete,
                    'wouldDeleteCount' => count($liabilitiesToDelete)
                ];
            }
            
            foreach ($liabilities as $liability) {
                $liabilityId = $liability['id'];
                
                $deleteUrl = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.delete";
                
                $deleteData = [
                    'entityTypeId' => 1040,
                    'id' => $liabilityId
                ];
                
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $deleteUrl);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($deleteData));
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_TIMEOUT, 30);
                
                $deleteResponse = curl_exec($ch);
                $deleteHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                
                if ($deleteHttpCode >= 200 && $deleteHttpCode < 300) {
                    $deletedCount++;
                } else {
                    $errors[] = [
                        'liabilityId' => $liabilityId,
                        'error' => 'Failed to delete',
                        'response' => $deleteResponse
                    ];
                }
            }
        }
    }
    
    return [
        'success' => true,
        'dryRun' => false,
        'deletedCount' => $deletedCount,
        'errors' => $errors
    ];
}

/**
 * Function to delete all existing cashflows for a contact
 * @param int $contactId - The contact ID
 * @param bool $dryRun - If true, only shows what would be deleted without actually deleting
 */
function deleteAllCashflowsForContact($contactId, $dryRun = false) {
    $listUrl = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.list";
    
    $listData = [
        'entityTypeId' => 179,
        'filter' => [
            'contactId' => $contactId
        ]
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $listUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($listData));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $deletedCount = 0;
    $errors = [];
    $cashflowsToDelete = [];
    
    if ($httpCode >= 200 && $httpCode < 300) {
        $data = json_decode($response, true);
        if (json_last_error() === JSON_ERROR_NONE && isset($data['result']['items'])) {
            $cashflows = $data['result']['items'];
            
            if ($dryRun) {
                foreach ($cashflows as $cashflow) {
                    $cashflowsToDelete[] = [
                        'id' => $cashflow['id'],
                        'title' => isset($cashflow['title']) ? $cashflow['title'] : 'Untitled',
                        'categoryId' => isset($cashflow['categoryId']) ? $cashflow['categoryId'] : 'N/A',
                        'opportunity' => isset($cashflow['opportunity']) ? $cashflow['opportunity'] : 0
                    ];
                }
                
                return [
                    'success' => true,
                    'dryRun' => true,
                    'cashflowsToDelete' => $cashflowsToDelete,
                    'wouldDeleteCount' => count($cashflowsToDelete)
                ];
            }
            
            foreach ($cashflows as $cashflow) {
                $cashflowId = $cashflow['id'];
                
                $deleteUrl = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.delete";
                
                $deleteData = [
                    'entityTypeId' => 179,
                    'id' => $cashflowId
                ];
                
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $deleteUrl);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($deleteData));
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_TIMEOUT, 30);
                
                $deleteResponse = curl_exec($ch);
                $deleteHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                
                if ($deleteHttpCode >= 200 && $deleteHttpCode < 300) {
                    $deletedCount++;
                } else {
                    $errors[] = [
                        'cashflowId' => $cashflowId,
                        'error' => 'Failed to delete',
                        'response' => $deleteResponse
                    ];
                }
            }
        }
    }
    
    return [
        'success' => true,
        'dryRun' => false,
        'deletedCount' => $deletedCount,
        'errors' => $errors
    ];
}

/**
 * Function to delete all existing financial goals for a contact
 * @param int $contactId - The contact ID
 * @param bool $dryRun - If true, only shows what would be deleted without actually deleting
 */
function deleteAllFinancialGoalsForContact($contactId, $dryRun = false) {
    $listUrl = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.list";
    
    $listData = [
        'entityTypeId' => 1050,
        'filter' => [
            'contactId' => $contactId
        ]
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $listUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($listData));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $deletedCount = 0;
    $errors = [];
    $goalsToDelete = [];
    
    if ($httpCode >= 200 && $httpCode < 300) {
        $data = json_decode($response, true);
        if (json_last_error() === JSON_ERROR_NONE && isset($data['result']['items'])) {
            $goals = $data['result']['items'];
            
            if ($dryRun) {
                foreach ($goals as $goal) {
                    $goalsToDelete[] = [
                        'id' => $goal['id'],
                        'title' => isset($goal['title']) ? $goal['title'] : 'Untitled'
                    ];
                }
                
                return [
                    'success' => true,
                    'dryRun' => true,
                    'goalsToDelete' => $goalsToDelete,
                    'wouldDeleteCount' => count($goalsToDelete)
                ];
            }
            
            foreach ($goals as $goal) {
                $goalId = $goal['id'];
                
                $deleteUrl = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.delete";
                
                $deleteData = [
                    'entityTypeId' => 1050,
                    'id' => $goalId
                ];
                
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $deleteUrl);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($deleteData));
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_TIMEOUT, 30);
                
                $deleteResponse = curl_exec($ch);
                $deleteHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                
                if ($deleteHttpCode >= 200 && $deleteHttpCode < 300) {
                    $deletedCount++;
                } else {
                    $errors[] = [
                        'goalId' => $goalId,
                        'error' => 'Failed to delete',
                        'response' => $deleteResponse
                    ];
                }
            }
        }
    }
    
    return [
        'success' => true,
        'dryRun' => false,
        'deletedCount' => $deletedCount,
        'errors' => $errors
    ];
}

/**
 * Function to delete all existing wealth protection/transfer records for a contact
 * @param int $contactId - The contact ID
 * @param bool $dryRun - If true, only shows what would be deleted without actually deleting
 */
function deleteAllWealthProtectionForContact($contactId, $dryRun = false) {
    $listUrl = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.list";
    
    $listData = [
        'entityTypeId' => 1066,
        'filter' => [
            'contactId' => $contactId
        ]
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $listUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($listData));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $deletedCount = 0;
    $errors = [];
    $protectionToDelete = [];
    
    if ($httpCode >= 200 && $httpCode < 300) {
        $data = json_decode($response, true);
        if (json_last_error() === JSON_ERROR_NONE && isset($data['result']['items'])) {
            $protectionItems = $data['result']['items'];
            
            if ($dryRun) {
                foreach ($protectionItems as $item) {
                    $protectionToDelete[] = [
                        'id' => $item['id'],
                        'title' => isset($item['title']) ? $item['title'] : 'Untitled',
                        'categoryId' => isset($item['categoryId']) ? $item['categoryId'] : 'N/A'
                    ];
                }
                
                return [
                    'success' => true,
                    'dryRun' => true,
                    'protectionToDelete' => $protectionToDelete,
                    'wouldDeleteCount' => count($protectionToDelete)
                ];
            }
            
            foreach ($protectionItems as $item) {
                $itemId = $item['id'];
                
                $deleteUrl = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.delete";
                
                $deleteData = [
                    'entityTypeId' => 1066,
                    'id' => $itemId
                ];
                
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $deleteUrl);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($deleteData));
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_TIMEOUT, 30);
                
                $deleteResponse = curl_exec($ch);
                $deleteHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                
                if ($deleteHttpCode >= 200 && $deleteHttpCode < 300) {
                    $deletedCount++;
                } else {
                    $errors[] = [
                        'itemId' => $itemId,
                        'error' => 'Failed to delete',
                        'response' => $deleteResponse
                    ];
                }
            }
        }
    }
    
    return [
        'success' => true,
        'dryRun' => false,
        'deletedCount' => $deletedCount,
        'errors' => $errors
    ];
}

/**
 * Function to create new asset from snapshot data
 */
function createAssetFromSnapshot($contactId, $snapshotAssetData) {
    $url = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.add";
    
    // Get title and opportunity from snapshot
    $assetTitle = isset($snapshotAssetData['title']) ? $snapshotAssetData['title'] : 'Restored Asset';
    $assetOpportunity = isset($snapshotAssetData['ufCrm51_1744107137']) ? $snapshotAssetData['ufCrm51_1744107137'] : 0;
    
    // Map snapshot fields back to original asset fields
    $createData = [
        'entityTypeId' => 152,
        'fields' => [
            'contactId' => $contactId,
            'title' => $assetTitle,
            'opportunity' => $assetOpportunity
        ]
    ];
    
    // Map all asset fields from snapshot to original
    // Asset Type
    if (isset($snapshotAssetData['ufCrm51_1763521026992'])) {
        $createData['fields']['ufCrm15_1654760474192'] = $snapshotAssetData['ufCrm51_1763521026992'];
    }
    
    // Asset Type Specify
    if (isset($snapshotAssetData['ufCrm51_1763521082301'])) {
        $createData['fields']['ufCrm15_1747639423570'] = $snapshotAssetData['ufCrm51_1763521082301'];
    }
    
    // Purpose
    if (isset($snapshotAssetData['ufCrm51_1763609762177'])) {
        $createData['fields']['ufCrm15_1743006480684'] = $snapshotAssetData['ufCrm51_1763609762177'];
    }
    
    // Purpose Specify
    if (isset($snapshotAssetData['ufCrm51_1763538893255'])) {
        $createData['fields']['ufCrm15_1747460504965'] = $snapshotAssetData['ufCrm51_1763538893255'];
    }
    
    // Asset Class
    if (isset($snapshotAssetData['ufCrm51_1763538932993'])) {
        $createData['fields']['ufCrm15_1755677642252'] = $snapshotAssetData['ufCrm51_1763538932993'];
    }
    
    // Expected Return
    if (isset($snapshotAssetData['ufCrm51_1763538965153'])) {
        $createData['fields']['ufCrm15_1742442992'] = $snapshotAssetData['ufCrm51_1763538965153'];
    }
    
    // Risk Level
    if (isset($snapshotAssetData['ufCrm51_1763538982259'])) {
        $createData['fields']['ufCrm15_1742443063'] = $snapshotAssetData['ufCrm51_1763538982259'];
    }
    
    // Current Value
    if (isset($snapshotAssetData['ufCrm51_1763538995984'])) {
        $createData['fields']['currentValue'] = $snapshotAssetData['ufCrm51_1763538995984'];
    }
    
    // Monthly Saving
    if (isset($snapshotAssetData['ufCrm51_1763539008406'])) {
        $createData['fields']['ufCrm15_1654762598271'] = $snapshotAssetData['ufCrm51_1763539008406'];
    }
    
    // Loan Review
    if (isset($snapshotAssetData['ufCrm51_1763539022334'])) {
        $createData['fields']['ufCrm15_1742443153'] = $snapshotAssetData['ufCrm51_1763539022334'];
    }
    
    // Required Financial Document
    if (isset($snapshotAssetData['ufCrm51_1763539052771'])) {
        $createData['fields']['ufCrm15_1742443239'] = $snapshotAssetData['ufCrm51_1763539052771'];
    }
    
    // Document Type
    if (isset($snapshotAssetData['ufCrm51_1763539132020'])) {
        $createData['fields']['ufCrm15_1742800444768'] = $snapshotAssetData['ufCrm51_1763539132020'];
    }
    
    // Account Number
    if (isset($snapshotAssetData['ufCrm51_1763539167560'])) {
        $createData['fields']['ufCrm15_1664934377437'] = $snapshotAssetData['ufCrm51_1763539167560'];
    }
    
    // Ownership
    if (isset($snapshotAssetData['ufCrm51_1763539334215'])) {
        $createData['fields']['ufCrm15_1743005709421'] = $snapshotAssetData['ufCrm51_1763539334215'];
    }
    
    // Joint Holder
    if (isset($snapshotAssetData['ufCrm51_1763539346579'])) {
        $createData['fields']['ufCrm15_1654762745787'] = $snapshotAssetData['ufCrm51_1763539346579'];
    }
    
    // Geographical
    if (isset($snapshotAssetData['ufCrm51_1763539358234'])) {
        $createData['fields']['ufCrm15_1744342015'] = $snapshotAssetData['ufCrm51_1763539358234'];
    }
    
    // Local Percent
    if (isset($snapshotAssetData['ufCrm51_1763539369734'])) {
        $createData['fields']['ufCrm15_1744342144'] = $snapshotAssetData['ufCrm51_1763539369734'];
    }
    
    // Foreign Percent
    if (isset($snapshotAssetData['ufCrm51_1763539409236'])) {
        $createData['fields']['ufCrm15_1744342190'] = $snapshotAssetData['ufCrm51_1763539409236'];
    }
    
    // Remarks
    if (isset($snapshotAssetData['ufCrm51_1763539431211'])) {
        $createData['fields']['ufCrm15_1742442662'] = $snapshotAssetData['ufCrm51_1763539431211'];
    }
    
    // Bank Name
    if (isset($snapshotAssetData['ufCrm51_1763539446705'])) {
        $createData['fields']['ufCrm15_1654762513663'] = $snapshotAssetData['ufCrm51_1763539446705'];
    }
    
    // Provider
    if (isset($snapshotAssetData['ufCrm51_1763539464286'])) {
        $createData['fields']['ufCrm15_1654763226213'] = $snapshotAssetData['ufCrm51_1763539464286'];
    }
    
    // Fund Name
    if (isset($snapshotAssetData['ufCrm51_1763539480963'])) {
        $createData['fields']['ufCrm15_1664934283330'] = $snapshotAssetData['ufCrm51_1763539480963'];
    }
    
    // Address
    if (isset($snapshotAssetData['ufCrm51_1763539494021'])) {
        $createData['fields']['ufCrm15_1654762526715'] = $snapshotAssetData['ufCrm51_1763539494021'];
    }
    
    // Maturity Date
    if (isset($snapshotAssetData['ufCrm51_1763539505369'])) {
        $createData['fields']['ufCrm15_1654762613368'] = $snapshotAssetData['ufCrm51_1763539505369'];
    }
    
    // Contribution Percent
    if (isset($snapshotAssetData['ufCrm51_1763539517191'])) {
        $createData['fields']['ufCrm15_1654762759587'] = $snapshotAssetData['ufCrm51_1763539517191'];
    }
    
    // Shariah Conventional
    if (isset($snapshotAssetData['ufCrm51_1763539529016'])) {
        $createData['fields']['ufCrm15_1743005995379'] = $snapshotAssetData['ufCrm51_1763539529016'];
    }
    
    // Source of Fund
    if (isset($snapshotAssetData['ufCrm51_1763539541426'])) {
        $createData['fields']['ufCrm15_1743005882149'] = $snapshotAssetData['ufCrm51_1763539541426'];
    }
    
    // Monthly Rental Income
    if (isset($snapshotAssetData['ufCrm51_1763617075536'])) {
        $createData['fields']['ufCrm15_1742445559'] = $snapshotAssetData['ufCrm51_1763617075536'];
    }
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($createData));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $data = json_decode($response, true);
    if ($httpCode >= 200 && $httpCode < 300 && json_last_error() === JSON_ERROR_NONE && isset($data['result'])) {
        return [
            'success' => true,
            'newAssetId' => $data['result'],
            'created' => true
        ];
    } else {
        return [
            'success' => false,
            'error' => 'Failed to create asset',
            'response' => $response
        ];
    }
}

/**
 * Function to create new liability from snapshot data
 */
function createLiabilityFromSnapshot($contactId, $snapshotLiabilityData) {
    $url = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.add";
    
    $liabilityTitle = isset($snapshotLiabilityData['title']) ? $snapshotLiabilityData['title'] : 'Restored Liability';
    $liabilityOpportunity = isset($snapshotLiabilityData['ufCrm51_1744107151']) ? $snapshotLiabilityData['ufCrm51_1744107151'] : 0;
    
    $createData = [
        'entityTypeId' => 1040,
        'fields' => [
            'contactId' => $contactId,
            'title' => $liabilityTitle,
            'opportunity' => $liabilityOpportunity
        ]
    ];
    
    // Liability Type
    if (isset($snapshotLiabilityData['ufCrm51_1763609915684'])) {
        $createData['fields']['ufCrm49_1742454972'] = $snapshotLiabilityData['ufCrm51_1763609915684'];
    }
    
    // Liability Type Specify
    if (isset($snapshotLiabilityData['ufCrm51_1763609934865'])) {
        $createData['fields']['ufCrm49_1747641948198'] = $snapshotLiabilityData['ufCrm51_1763609934865'];
    }
    
    // Bank Name
    if (isset($snapshotLiabilityData['ufCrm51_1763539431211'])) {
        $createData['fields']['ufCrm49_1742455142'] = $snapshotLiabilityData['ufCrm51_1763539431211'];
    }
    
    // Current Outstanding
    if (isset($snapshotLiabilityData['ufCrm51_1763610142619'])) {
        $createData['fields']['opportunity'] = $snapshotLiabilityData['ufCrm51_1763610142619'];
    }
    
    // Monthly Repayment
    if (isset($snapshotLiabilityData['ufCrm51_1763610180499'])) {
        $createData['fields']['ufCrm49_1742455174'] = $snapshotLiabilityData['ufCrm51_1763610180499'];
    }
    
    // Loan Review
    if (isset($snapshotLiabilityData['ufCrm51_1763539022334'])) {
        $createData['fields']['ufCrm49_1742455189'] = $snapshotLiabilityData['ufCrm51_1763539022334'];
    }
    
    // Interest Rate
    if (isset($snapshotLiabilityData['ufCrm51_1763610333239'])) {
        $createData['fields']['ufCrm49_1742455243'] = $snapshotLiabilityData['ufCrm51_1763610333239'];
    }
    
    // Initial Amount
    if (isset($snapshotLiabilityData['ufCrm51_1763610381307'])) {
        $createData['fields']['ufCrm49_1742455288'] = $snapshotLiabilityData['ufCrm51_1763610381307'];
    }
    
    // Begin Date
    if (isset($snapshotLiabilityData['ufCrm51_1763610590489'])) {
        $createData['fields']['ufCrm49_1742455324'] = $snapshotLiabilityData['ufCrm51_1763610590489'];
    }
    
    // End Date
    if (isset($snapshotLiabilityData['ufCrm51_1763610611332'])) {
        $createData['fields']['ufCrm49_1742455341'] = $snapshotLiabilityData['ufCrm51_1763610611332'];
    }
    
    // Required Financial Documents
    if (isset($snapshotLiabilityData['ufCrm51_1763539035821'])) {
        $createData['fields']['ufCrm49_1742455440'] = $snapshotLiabilityData['ufCrm51_1763539035821'];
    }
    
    // Document Type
    if (isset($snapshotLiabilityData['ufCrm51_1763539052771'])) {
        $createData['fields']['ufCrm49_1742802036'] = $snapshotLiabilityData['ufCrm51_1763539052771'];
    }
    
    // Joint Holder
    if (isset($snapshotLiabilityData['ufCrm51_1763539334215'])) {
        $createData['fields']['ufCrm49_1742455630'] = $snapshotLiabilityData['ufCrm51_1763539334215'];
    }
    
    // Remarks
    if (isset($snapshotLiabilityData['ufCrm51_1763539409236'])) {
        $createData['fields']['ufCrm49_1742455662'] = $snapshotLiabilityData['ufCrm51_1763539409236'];
    }
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($createData));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $data = json_decode($response, true);
    if ($httpCode >= 200 && $httpCode < 300 && json_last_error() === JSON_ERROR_NONE && isset($data['result'])) {
        return [
            'success' => true,
            'newLiabilityId' => $data['result'],
            'created' => true
        ];
    } else {
        return [
            'success' => false,
            'error' => 'Failed to create liability',
            'response' => $response
        ];
    }
}

/**
 * Function to create new cashflow from snapshot data
 */
function createCashflowFromSnapshot($contactId, $snapshotCashflowData) {
    $url = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.add";
    
    $cashflowTitle = isset($snapshotCashflowData['title']) ? $snapshotCashflowData['title'] : 'Restored Cashflow';
    
    // Determine the category based on which opportunity field is populated
    $categoryId = null;
    $opportunity = 0;
    
    if (isset($snapshotCashflowData['ufCrm51_1744107159']) && !empty($snapshotCashflowData['ufCrm51_1744107159'])) {
        $categoryId = 45; // Income
        $opportunity = $snapshotCashflowData['ufCrm51_1744107159'];
    } elseif (isset($snapshotCashflowData['ufCrm51_1744107168']) && !empty($snapshotCashflowData['ufCrm51_1744107168'])) {
        $categoryId = 47; // Expenses
        $opportunity = $snapshotCashflowData['ufCrm51_1744107168'];
    } elseif (isset($snapshotCashflowData['ufCrm51_1744107177']) && !empty($snapshotCashflowData['ufCrm51_1744107177'])) {
        $categoryId = 117; // Saving
        $opportunity = $snapshotCashflowData['ufCrm51_1744107177'];
    } elseif (isset($snapshotCashflowData['ufCrm51_1744107199']) && !empty($snapshotCashflowData['ufCrm51_1744107199'])) {
        $categoryId = 119; // Commitment
        $opportunity = $snapshotCashflowData['ufCrm51_1744107199'];
    } elseif (isset($snapshotCashflowData['ufCrm51_1744107209']) && !empty($snapshotCashflowData['ufCrm51_1744107209'])) {
        $categoryId = 141; // Support
        $opportunity = $snapshotCashflowData['ufCrm51_1744107209'];
    }
    
    if ($categoryId === null) {
        return [
            'success' => false,
            'error' => 'Could not determine cashflow category'
        ];
    }
    
    $createData = [
        'entityTypeId' => 179,
        'fields' => [
            'contactId' => $contactId,
            'categoryId' => $categoryId,
            'title' => $cashflowTitle,
            'opportunity' => $opportunity
        ]
    ];
    
    // Income Source
    if (isset($snapshotCashflowData['ufCrm51_1763616936389'])) {
        $createData['fields']['title'] = $snapshotCashflowData['ufCrm51_1763616936389'];
    }
    
    // Please Specify
    if (isset($snapshotCashflowData['ufCrm51_1763616962395'])) {
        $createData['fields']['ufCrm27_1747206506862'] = $snapshotCashflowData['ufCrm51_1763616962395'];
    }
    
    // Subject to EPF
    if (isset($snapshotCashflowData['ufCrm51_1763617143052'])) {
        $createData['fields']['ufCrm27_1742803829747'] = $snapshotCashflowData['ufCrm51_1763617143052'];
    }
    
    // Subject to Tax
    if (isset($snapshotCashflowData['ufCrm51_1763617288330'])) {
        $createData['fields']['ufCrm27_1742803841292'] = $snapshotCashflowData['ufCrm51_1763617288330'];
    }
    
    // Pension Is Included
    if (isset($snapshotCashflowData['ufCrm51_1763617320079'])) {
        $createData['fields']['ufCrm27_1742803917371'] = $snapshotCashflowData['ufCrm51_1763617320079'];
    }
    
    // Increment
    if (isset($snapshotCashflowData['ufCrm51_1763617353776'])) {
        $createData['fields']['ufCrm27_1742803967008'] = $snapshotCashflowData['ufCrm51_1763617353776'];
    }
    
    // Notes
    if (isset($snapshotCashflowData['ufCrm51_1763617365463'])) {
        $createData['fields']['ufCrm27_1742803981172'] = $snapshotCashflowData['ufCrm51_1763617365463'];
    }
    
    // Expenses Category
    if (isset($snapshotCashflowData['ufCrm51_1763617534702'])) {
        $createData['fields']['ufCrm27_1742806398028'] = $snapshotCashflowData['ufCrm51_1763617534702'];
    }
    
    // Expenses Title
    if (isset($snapshotCashflowData['ufCrm51_1763617667654'])) {
        $createData['fields']['title'] = $snapshotCashflowData['ufCrm51_1763617667654'];
    }
    
    // Retirement Expenses
    if (isset($snapshotCashflowData['ufCrm51_1763617717047'])) {
        $createData['fields']['ufCrm27_1742804894916'] = $snapshotCashflowData['ufCrm51_1763617717047'];
    }
    
    // Inflation Rate
    if (isset($snapshotCashflowData['ufCrm51_1763617783600'])) {
        $createData['fields']['ufCrm27_1751609417130'] = $snapshotCashflowData['ufCrm51_1763617783600'];
    }
    
    // Age
    if (isset($snapshotCashflowData['ufCrm51_1763617793520'])) {
        $createData['fields']['ufCrm27_1751609439829'] = $snapshotCashflowData['ufCrm51_1763617793520'];
    }
    
    // Saving Type
    if (isset($snapshotCashflowData['ufCrm51_1763617969555'])) {
        $createData['fields']['ufCrm27_1743693336171'] = $snapshotCashflowData['ufCrm51_1763617969555'];
    }
    
    // Saving Detail
    if (isset($snapshotCashflowData['ufCrm51_1763618004523'])) {
        $createData['fields']['ufCrm27_1760673033662'] = $snapshotCashflowData['ufCrm51_1763618004523'];
    }
    
    // Commitment Category
    if (isset($snapshotCashflowData['ufCrm51_1763618320095'])) {
        $createData['fields']['ufCrm27_1742809052203'] = $snapshotCashflowData['ufCrm51_1763618320095'];
    }
    
    // Commitment Detail
    if (isset($snapshotCashflowData['ufCrm51_1763618357141'])) {
        $createData['fields']['ufCrm27_1760673033662'] = $snapshotCashflowData['ufCrm51_1763618357141'];
    }
    
    // Support Category
    if (isset($snapshotCashflowData['ufCrm51_1763618506017'])) {
        $createData['fields']['ufCrm27_1753256139433'] = $snapshotCashflowData['ufCrm51_1763618506017'];
    }
    
    // Support Detail
    if (isset($snapshotCashflowData['ufCrm51_1763618521717'])) {
        $createData['fields']['ufCrm27_1760673033662'] = $snapshotCashflowData['ufCrm51_1763618521717'];
    }
    
    // Personal Family
    if (isset($snapshotCashflowData['ufCrm51_1763617495515'])) {
        $createData['fields']['ufCrm27_1742806865669'] = $snapshotCashflowData['ufCrm51_1763617495515'];
    }
    
    // Subcategory
    if (isset($snapshotCashflowData['ufCrm51_1763617604400'])) {
        $createData['fields']['ufCrm27_1760673033662'] = $snapshotCashflowData['ufCrm51_1763617604400'];
    }
    
    // Amount
    if (isset($snapshotCashflowData['ufCrm51_1763617075536'])) {
        $createData['fields']['opportunity'] = $snapshotCashflowData['ufCrm51_1763617075536'];
    }
    
    // Frequency
    if (isset($snapshotCashflowData['ufCrm51_1763617123340'])) {
        $createData['fields']['ufCrm27_1742803893546'] = $snapshotCashflowData['ufCrm51_1763617123340'];
    }
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($createData));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $data = json_decode($response, true);
    if ($httpCode >= 200 && $httpCode < 300 && json_last_error() === JSON_ERROR_NONE && isset($data['result'])) {
        return [
            'success' => true,
            'newCashflowId' => $data['result'],
            'created' => true,
            'category' => $categoryId
        ];
    } else {
        return [
            'success' => false,
            'error' => 'Failed to create cashflow',
            'response' => $response
        ];
    }
}

/**
 * Function to create new financial goal from snapshot data
 */
function createFinancialGoalFromSnapshot($contactId, $snapshotGoalData) {
    $url = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.add";
    
    $goalTitle = isset($snapshotGoalData['title']) ? $snapshotGoalData['title'] : 'Restored Goal';
    $goalOpportunity = isset($snapshotGoalData['ufCrm51_1744107137']) ? $snapshotGoalData['ufCrm51_1744107137'] : 0;
    
    $createData = [
        'entityTypeId' => 1050,
        'fields' => [
            'contactId' => $contactId,
            'title' => $goalTitle,
            'opportunity' => $goalOpportunity
        ]
    ];
    
    // Map all 40 financial goal fields
    $fieldMappings = [
        'ufCrm51_1763687935023' => 'title', // Goal Type
        'ufCrm51_1764317960530' => 'ufCrm53_1747715267177', // Other Goals
        'ufCrm51_1763687905032' => 'UF_CRM_53_1751621843', // Select Child
        'ufCrm51_1763688000959' => 'ufCrm53_1745478967684', // Name of Child
        'ufCrm51_1763694170723' => 'ufCrm53_1745478983865', // Level of Education
        'ufCrm51_1763688025222' => 'ufCrm53_1745479006452', // Entry Age
        'ufCrm51_1763688047391' => 'ufCrm53_1745479025815', // Current Age of Child
        'ufCrm51_1763688066644' => 'ufCrm53_1746406732', // No of Years to Tertiary Education
        'ufCrm51_1763688090658' => 'ufCrm53_1745479017875', // Planning For
        'ufCrm51_1763689011454' => 'ufCrm53_1745479062927', // Living Expenses
        'ufCrm51_1763689031191' => 'ufCrm53_1745479076561', // Travel Transport Expenses
        'ufCrm51_1763689089121' => 'ufCrm53_1745479086999', // Necessities
        'ufCrm51_1763689098589' => 'ufCrm53_1745479095551', // Other Expenses
        'ufCrm51_1763688201487' => 'ufCrm53_1745196292772', // Priority
        'ufCrm51_1763688263342' => 'ufCrm53_1746406677', // Current Age
        'ufCrm51_1763688290348' => 'ufCrm53_1745196310080', // Target Retirement Age
        'ufCrm51_1763688326835' => 'ufCrm53_1746406732', // Years to Save
        'ufCrm51_1763688347725' => 'ufCrm53_1760433565002', // Target Life Expectancy
        'ufCrm51_1763689140236' => 'ufCrm53_1752034580928', // Target Retirement Expenses
        'ufCrm51_1763689161155' => 'ufCrm53_1752034599918', // Current Salary Increment
        'ufCrm51_1763689177778' => 'ufCrm53_1752034638581', // Gratuity
        'ufCrm51_1763689188951' => 'ufCrm53_1752034645478', // Pension Monthly
        'ufCrm51_1763688747953' => 'ufCrm53_1745196310080', // Target Age
        'ufCrm51_1763689482060' => 'ufCrm53_1745196330028', // Current Cost
        'ufCrm51_1763617717047' => 'ufCrm53_1746406759', // Inflation Rate
        'ufCrm51_1763689547818' => 'ufCrm53_1746406818', // Available Funds
        'ufCrm51_1763689578457' => 'ufCrm53_1746406886', // Monthly Available Savings
        'ufCrm51_1763689603348' => 'ufCrm53_1746406908', // Investment Return Rate
        'ufCrm51_1763689624312' => 'ufCrm53_1746406759', // Education Inflation Rate
        'ufCrm51_1763689767601' => 'ufCrm53_1746583264316', // Future Value
        'ufCrm51_1763689690242' => 'ufCrm53_1746406818', // Future Value Available Funds
        'ufCrm51_1763689716695' => 'ufCrm53_1746407032', // Future Value Monthly Available Savings
        'ufCrm51_1763689729437' => 'ufCrm53_1746406951', // Shortfall Surplus
        'ufCrm51_1763689741852' => 'ufCrm53_1746406970', // Expected Return
        'ufCrm51_1763689757263' => 'ufCrm53_1746406992', // Lump Sum Required
        'ufCrm51_1763689769364' => 'ufCrm53_1746407006', // Annual Savings Needed
        'ufCrm51_1763689781604' => 'ufCrm53_1746407019', // Monthly Savings Needed
        'ufCrm51_1763689794920' => 'ufCrm53_1746407032', // Future Value Accumulated
        'ufCrm51_1763689810821' => 'ufCrm53_1746437622016', // Final Shortfall Surplus
        'ufCrm51_1763689831896' => 'ufCrm53_1746608484861' // Amount Needed at Age of Entry
    ];
    
    foreach ($fieldMappings as $snapshotField => $originalField) {
        if (isset($snapshotGoalData[$snapshotField])) {
            if ($originalField === 'title') {
                $createData['fields']['title'] = $snapshotGoalData[$snapshotField];
            } else {
                $createData['fields'][$originalField] = $snapshotGoalData[$snapshotField];
            }
        }
    }
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($createData));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $data = json_decode($response, true);
    if ($httpCode >= 200 && $httpCode < 300 && json_last_error() === JSON_ERROR_NONE && isset($data['result'])) {
        return [
            'success' => true,
            'newGoalId' => $data['result'],
            'created' => true
        ];
    } else {
        return [
            'success' => false,
            'error' => 'Failed to create financial goal',
            'response' => $response
        ];
    }
}

/**
 * Function to create new wealth protection from snapshot data
 */
function createWealthProtectionFromSnapshot($contactId, $snapshotProtectionData) {
    $url = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.add";
    
    $protectionTitle = isset($snapshotProtectionData['title']) ? $snapshotProtectionData['title'] : 'Restored Protection';
    $protectionOpportunity = isset($snapshotProtectionData['ufCrm51_1744107137']) ? $snapshotProtectionData['ufCrm51_1744107137'] : 0;
    
    $createData = [
        'entityTypeId' => 1066,
        'fields' => [
            'contactId' => $contactId,
            'categoryId' => 139, // Wealth Protection category
            'title' => $protectionTitle,
            'opportunity' => $protectionOpportunity
        ]
    ];
    
    // Map all wealth protection fields
    $fieldMappings = [
        'ufCrm51_1763690315181' => 'ufCrm59_1752543330507', // Insurance Provider
        'ufCrm51_1763690326853' => 'ufCrm59_1752543341346', // Policy Owner
        'ufCrm51_1763690333520' => 'ufCrm59_1752543352886', // Insured
        'ufCrm51_1763690341623' => 'ufCrm59_1752543365992', // Plan Name
        'ufCrm51_1763690352006' => 'ufCrm59_1752543379885', // Plan Type
        'ufCrm51_1763690365349' => 'ufCrm59_1752543701188', // Policy No
        'ufCrm51_1763690382638' => 'ufCrm59_1752543712024', // Effective Date
        'ufCrm51_1763539480963' => 'ufCrm59_1752543722967', // Maturity Date
        'ufCrm51_1763690424857' => 'ufCrm59_1752543764740', // Fund Name
        'ufCrm51_1763690440162' => 'ufCrm59_1752543777596', // Current Cash Value
        'ufCrm51_1763690467517' => 'ufCrm59_1752543787306', // Maturity Benefit
        'ufCrm51_1763690552808' => 'ufCrm59_1752543797994', // Last Payment Date
        'ufCrm51_1763690561155' => 'ufCrm59_1752543808625', // Payment Mode
        'ufCrm51_1763690571328' => 'ufCrm59_1752543822089', // Payment Method
        'ufCrm51_1763690581732' => 'ufCrm59_1752543831009', // Actual Payment
        'ufCrm51_1763690593551' => 'ufCrm59_1752543850108', // Annual Premium
        'ufCrm51_1763691205323' => 'ufCrm59_1752544326501', // Beneficiary
        'ufCrm51_1763691234490' => 'ufCrm59_1752544334814', // Relationship
        'ufCrm51_1763691244010' => 'ufCrm59_1752544344767', // Special Clause
        'ufCrm51_1763691253578' => 'ufCrm59_1752544379688', // Loading
        'ufCrm51_1763691263726' => 'ufCrm59_1752544389890', // Exclusion Clause
        'ufCrm51_1763691284115' => 'ufCrm59_1752544758876', // Death
        'ufCrm51_1763691301991' => 'ufCrm59_1752544768010', // TPD
        'ufCrm51_1763691312406' => 'ufCrm59_1752544782256', // Age
        'ufCrm51_1763691335622' => 'ufCrm59_1752544797529', // Critical Illness
        'ufCrm51_1763691349375' => 'ufCrm59_1752544855502', // Accelerated
        'ufCrm51_1763691590765' => 'ufCrm59_1752558449595', // Personal Accident
        'ufCrm51_1763691610884' => 'ufCrm59_1752558461000', // Medical Reimbursement
        'ufCrm51_1763691631285' => 'ufCrm59_1752558469036', // Weekly Indemnity
        'ufCrm51_1763691725462' => 'ufCrm59_1752558505225', // Plan Name Hospitalization
        'ufCrm51_1763691737115' => 'ufCrm59_1752558513360', // Room And Board
        'ufCrm51_1763691748642' => 'ufCrm59_1752558522283', // Annual Limit
        'ufCrm51_1763691761156' => 'ufCrm59_1752558533006', // Lifetime Limit
        'ufCrm51_1763691781672' => 'ufCrm59_1752558542692', // Deductible
        'ufCrm51_1763691796531' => 'ufCrm59_1752558553118', // Deductible Remarks
        'ufCrm51_1763539409236' => 'ufCrm59_1752558568265', // Remarks Hospitalization
        'ufCrm51_1763691826094' => 'ufCrm59_1752558580087', // Waiver Of Premium
        'ufCrm51_1763691885782' => 'ufCrm59_1752558602687', // Parent Waiver Of Premium
        'ufCrm51_1763691893323' => 'ufCrm59_1752558625030' // Other Rider
    ];
    
    foreach ($fieldMappings as $snapshotField => $originalField) {
        if (isset($snapshotProtectionData[$snapshotField])) {
            $createData['fields'][$originalField] = $snapshotProtectionData[$snapshotField];
        }
    }
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($createData));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $data = json_decode($response, true);
    if ($httpCode >= 200 && $httpCode < 300 && json_last_error() === JSON_ERROR_NONE && isset($data['result'])) {
        return [
            'success' => true,
            'newProtectionId' => $data['result'],
            'created' => true
        ];
    } else {
        return [
            'success' => false,
            'error' => 'Failed to create wealth protection',
            'response' => $response
        ];
    }
}

/**
 * Function to create new wealth transfer from snapshot data
 */
function createWealthTransferFromSnapshot($contactId, $snapshotTransferData) {
    $url = "https://wva.bitrix24.com/rest/7227/hgrth4dqtuswour1/crm.item.add";
    
    $transferTitle = isset($snapshotTransferData['title']) ? $snapshotTransferData['title'] : 'Restored Transfer';
    $transferOpportunity = isset($snapshotTransferData['ufCrm51_1744107137']) ? $snapshotTransferData['ufCrm51_1744107137'] : 0;
    
    $createData = [
        'entityTypeId' => 1066,
        'fields' => [
            'contactId' => $contactId,
            'categoryId' => 143, // Wealth Transfer category
            'title' => $transferTitle,
            'opportunity' => $transferOpportunity
        ]
    ];
    
    // Map all wealth transfer fields
    $fieldMappings = [
        'ufCrm51_1763693390383' => 'ufCrm59_1753339530748', // Written A Wasiat/Will Before
        'ufCrm51_1763693430229' => 'ufCrm59_1753339557081', // If Yes Please State Which Country
        'ufCrm51_1763693502849' => 'ufCrm59_1753339569479', // Please State No Of Years Needed
        'ufCrm51_1763693516017' => 'ufCrm59_1753339581506', // Year Drawn
        'ufCrm51_1763693532698' => 'ufCrm59_1753339592386', // Year Last Reviewed
        'ufCrm51_1763693548968' => 'ufCrm59_1753339601059', // Reviewed Will In Last 2 Years
        'ufCrm51_1763693752615' => 'ufCrm59_1753339616458', // Employee Provident Fund
        'ufCrm51_1763693774130' => 'ufCrm59_1753339634595', // Insurance Policy FSA 2013
        'ufCrm51_1763693799495' => 'ufCrm59_1753339924619', // Hibah Your Takaful Certificates
        'ufCrm51_1763693864661' => 'ufCrm59_1753339943609', // Sufficient Funding For Estate
        'ufCrm51_1763693898126' => 'ufCrm59_1753339955986', // Family Members Know Where To Locate Will
        'ufCrm51_1763693922049' => 'ufCrm59_1753339965761', // Set Up Any Trust
        'ufCrm51_1763693942528' => 'ufCrm59_1753339977886', // Family Members Know Financial Records
        'ufCrm51_1763694011897' => 'ufCrm59_1753339989721', // Succession Plan For Business
        'ufCrm51_1763694042174' => 'ufCrm59_1753340002621' // Buy Sell Agreement
    ];
    
    foreach ($fieldMappings as $snapshotField => $originalField) {
        if (isset($snapshotTransferData[$snapshotField])) {
            $createData['fields'][$originalField] = $snapshotTransferData[$snapshotField];
        }
    }
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($createData));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $data = json_decode($response, true);
    if ($httpCode >= 200 && $httpCode < 300 && json_last_error() === JSON_ERROR_NONE && isset($data['result'])) {
        return [
            'success' => true,
            'newTransferId' => $data['result'],
            'created' => true
        ];
    } else {
        return [
            'success' => false,
            'error' => 'Failed to create wealth transfer',
            'response' => $response
        ];
    }
}

// Initialize result array
$result = [
    'success' => true,
    'snapshotId' => $snapshotId,
    'restored' => []
];

// Step 1: Get snapshot parent to retrieve contactId
$snapshotParentResult = getSnapshotParent($snapshotId);

if (!$snapshotParentResult['success']) {
    echo json_encode([
        'success' => false,
        'error' => 'Failed to retrieve snapshot parent',
        'details' => $snapshotParentResult
    ]);
    exit;
}

$snapshotParent = $snapshotParentResult['data'];
$contactId = isset($snapshotParent['contactId']) ? $snapshotParent['contactId'] : null;

if (empty($contactId)) {
    echo json_encode([
        'success' => false,
        'error' => 'Contact ID not found in snapshot parent'
    ]);
    exit;
}

$result['contactId'] = $contactId;

// Step 2: Delete all existing data for this contact (or show what would be deleted in dry run)
$deleteAssetResult = deleteAllAssetsForContact($contactId, $dryRun);
$deleteLiabilityResult = deleteAllLiabilitiesForContact($contactId, $dryRun);
$deleteCashflowResult = deleteAllCashflowsForContact($contactId, $dryRun);
$deleteGoalResult = deleteAllFinancialGoalsForContact($contactId, $dryRun);
$deleteProtectionResult = deleteAllWealthProtectionForContact($contactId, $dryRun);

if ($dryRun) {
    // In dry run mode, show what would be deleted
    $result['dryRun'] = true;
    $result['message'] = 'DRY RUN MODE: No changes were made. This shows what WOULD happen.';
    $result['wouldDelete'] = [
        'assets' => $deleteAssetResult['assetsToDelete'],
        'assets_count' => $deleteAssetResult['wouldDeleteCount'],
        'liabilities' => $deleteLiabilityResult['liabilitiesToDelete'],
        'liabilities_count' => $deleteLiabilityResult['wouldDeleteCount'],
        'cashflows' => $deleteCashflowResult['cashflowsToDelete'],
        'cashflows_count' => $deleteCashflowResult['wouldDeleteCount'],
        'financialGoals' => $deleteGoalResult['goalsToDelete'],
        'financialGoals_count' => $deleteGoalResult['wouldDeleteCount'],
        'wealthProtection' => $deleteProtectionResult['protectionToDelete'],
        'wealthProtection_count' => $deleteProtectionResult['wouldDeleteCount']
    ];
} else {
    $result['deleted'] = [
        'assets_deleted_count' => $deleteAssetResult['deletedCount'],
        'assets_delete_errors' => $deleteAssetResult['errors'],
        'liabilities_deleted_count' => $deleteLiabilityResult['deletedCount'],
        'liabilities_delete_errors' => $deleteLiabilityResult['errors'],
        'cashflows_deleted_count' => $deleteCashflowResult['deletedCount'],
        'cashflows_delete_errors' => $deleteCashflowResult['errors'],
        'financialGoals_deleted_count' => $deleteGoalResult['deletedCount'],
        'financialGoals_delete_errors' => $deleteGoalResult['errors'],
        'wealthProtection_deleted_count' => $deleteProtectionResult['deletedCount'],
        'wealthProtection_delete_errors' => $deleteProtectionResult['errors']
    ];
}

// Step 3: Restore all entity types from snapshot (or preview in dry run)
$assetDetailsResult = getSnapshotDetails($snapshotId, 123);

if ($assetDetailsResult['success'] && !empty($assetDetailsResult['data'])) {
    $restoredAssets = [];
    
    foreach ($assetDetailsResult['data'] as $snapshotAsset) {
        $assetTitle = isset($snapshotAsset['title']) ? $snapshotAsset['title'] : 'Restored Asset';
        $assetOpportunity = isset($snapshotAsset['ufCrm51_1744107137']) ? $snapshotAsset['ufCrm51_1744107137'] : 0;
        
        if ($dryRun) {
            // In dry run, just show what would be created without actually creating
            $restoredAssets[] = [
                'title' => $assetTitle,
                'opportunity' => $assetOpportunity,
                'snapshotAssetId' => $snapshotAsset['id'],
                'wouldBeCreated' => true
            ];
        } else {
            // Actually create new asset from snapshot data
            $createResult = createAssetFromSnapshot($contactId, $snapshotAsset);
            
            $restoredAssets[] = [
                'title' => $assetTitle,
                'snapshotAssetId' => $snapshotAsset['id'],
                'newAssetId' => $createResult['success'] ? $createResult['newAssetId'] : null,
                'created' => $createResult['success'],
                'error' => $createResult['success'] ? null : $createResult['error']
            ];
        }
    }
    
    if ($dryRun) {
        $result['wouldRestore'] = [
            'assets' => $restoredAssets,
            'count' => count($restoredAssets)
        ];
    } else {
        $result['restored'] = [
            'assets' => $restoredAssets,
            'assets_count' => count($restoredAssets)
        ];
    }
} else {
    if ($dryRun) {
        $result['wouldRestore'] = [
            'assets' => [],
            'count' => 0
        ];
    } else {
        $result['restored'] = [
            'assets' => [],
            'assets_count' => 0
        ];
    }
    if (!$assetDetailsResult['success']) {
        $result['assets_error'] = $assetDetailsResult['error'];
    }
}

// Step 4: Restore Liabilities (Category 125)
$liabilityDetailsResult = getSnapshotDetails($snapshotId, 125);

if ($liabilityDetailsResult['success'] && !empty($liabilityDetailsResult['data'])) {
    $restoredLiabilities = [];
    
    foreach ($liabilityDetailsResult['data'] as $snapshotLiability) {
        $liabilityTitle = isset($snapshotLiability['title']) ? $snapshotLiability['title'] : 'Restored Liability';
        $liabilityOpportunity = isset($snapshotLiability['ufCrm51_1744107151']) ? $snapshotLiability['ufCrm51_1744107151'] : 0;
        
        if ($dryRun) {
            $restoredLiabilities[] = [
                'title' => $liabilityTitle,
                'opportunity' => $liabilityOpportunity,
                'snapshotLiabilityId' => $snapshotLiability['id'],
                'wouldBeCreated' => true
            ];
        } else {
            $createResult = createLiabilityFromSnapshot($contactId, $snapshotLiability);
            
            $restoredLiabilities[] = [
                'title' => $liabilityTitle,
                'snapshotLiabilityId' => $snapshotLiability['id'],
                'newLiabilityId' => $createResult['success'] ? $createResult['newLiabilityId'] : null,
                'created' => $createResult['success'],
                'error' => $createResult['success'] ? null : $createResult['error']
            ];
        }
    }
    
    if ($dryRun) {
        $result['wouldRestore']['liabilities'] = $restoredLiabilities;
        $result['wouldRestore']['liabilities_count'] = count($restoredLiabilities);
    } else {
        $result['restored']['liabilities'] = $restoredLiabilities;
        $result['restored']['liabilities_count'] = count($restoredLiabilities);
    }
} else {
    if ($dryRun) {
        $result['wouldRestore']['liabilities'] = [];
        $result['wouldRestore']['liabilities_count'] = 0;
    } else {
        $result['restored']['liabilities'] = [];
        $result['restored']['liabilities_count'] = 0;
    }
}

// Step 5: Restore Cashflows (Category 127)
$cashflowDetailsResult = getSnapshotDetails($snapshotId, 127);

if ($cashflowDetailsResult['success'] && !empty($cashflowDetailsResult['data'])) {
    $restoredCashflows = [];
    
    foreach ($cashflowDetailsResult['data'] as $snapshotCashflow) {
        $cashflowTitle = isset($snapshotCashflow['title']) ? $snapshotCashflow['title'] : 'Restored Cashflow';
        
        if ($dryRun) {
            $restoredCashflows[] = [
                'title' => $cashflowTitle,
                'snapshotCashflowId' => $snapshotCashflow['id'],
                'wouldBeCreated' => true
            ];
        } else {
            $createResult = createCashflowFromSnapshot($contactId, $snapshotCashflow);
            
            $restoredCashflows[] = [
                'title' => $cashflowTitle,
                'snapshotCashflowId' => $snapshotCashflow['id'],
                'newCashflowId' => $createResult['success'] ? $createResult['newCashflowId'] : null,
                'category' => $createResult['success'] ? $createResult['category'] : null,
                'created' => $createResult['success'],
                'error' => $createResult['success'] ? null : $createResult['error']
            ];
        }
    }
    
    if ($dryRun) {
        $result['wouldRestore']['cashflows'] = $restoredCashflows;
        $result['wouldRestore']['cashflows_count'] = count($restoredCashflows);
    } else {
        $result['restored']['cashflows'] = $restoredCashflows;
        $result['restored']['cashflows_count'] = count($restoredCashflows);
    }
} else {
    if ($dryRun) {
        $result['wouldRestore']['cashflows'] = [];
        $result['wouldRestore']['cashflows_count'] = 0;
    } else {
        $result['restored']['cashflows'] = [];
        $result['restored']['cashflows_count'] = 0;
    }
}

// Step 6: Restore Financial Goals (Category 157)
$goalDetailsResult = getSnapshotDetails($snapshotId, 157);

if ($goalDetailsResult['success'] && !empty($goalDetailsResult['data'])) {
    $restoredGoals = [];
    
    foreach ($goalDetailsResult['data'] as $snapshotGoal) {
        $goalTitle = isset($snapshotGoal['title']) ? $snapshotGoal['title'] : 'Restored Goal';
        
        if ($dryRun) {
            $restoredGoals[] = [
                'title' => $goalTitle,
                'snapshotGoalId' => $snapshotGoal['id'],
                'wouldBeCreated' => true
            ];
        } else {
            $createResult = createFinancialGoalFromSnapshot($contactId, $snapshotGoal);
            
            $restoredGoals[] = [
                'title' => $goalTitle,
                'snapshotGoalId' => $snapshotGoal['id'],
                'newGoalId' => $createResult['success'] ? $createResult['newGoalId'] : null,
                'created' => $createResult['success'],
                'error' => $createResult['success'] ? null : $createResult['error']
            ];
        }
    }
    
    if ($dryRun) {
        $result['wouldRestore']['financialGoals'] = $restoredGoals;
        $result['wouldRestore']['financialGoals_count'] = count($restoredGoals);
    } else {
        $result['restored']['financialGoals'] = $restoredGoals;
        $result['restored']['financialGoals_count'] = count($restoredGoals);
    }
} else {
    if ($dryRun) {
        $result['wouldRestore']['financialGoals'] = [];
        $result['wouldRestore']['financialGoals_count'] = 0;
    } else {
        $result['restored']['financialGoals'] = [];
        $result['restored']['financialGoals_count'] = 0;
    }
}

// Step 7: Restore Wealth Protection (Category 159)
$protectionDetailsResult = getSnapshotDetails($snapshotId, 159);

if ($protectionDetailsResult['success'] && !empty($protectionDetailsResult['data'])) {
    $restoredProtection = [];
    
    foreach ($protectionDetailsResult['data'] as $snapshotProtection) {
        $protectionTitle = isset($snapshotProtection['title']) ? $snapshotProtection['title'] : 'Restored Protection';
        
        if ($dryRun) {
            $restoredProtection[] = [
                'title' => $protectionTitle,
                'snapshotProtectionId' => $snapshotProtection['id'],
                'wouldBeCreated' => true
            ];
        } else {
            $createResult = createWealthProtectionFromSnapshot($contactId, $snapshotProtection);
            
            $restoredProtection[] = [
                'title' => $protectionTitle,
                'snapshotProtectionId' => $snapshotProtection['id'],
                'newProtectionId' => $createResult['success'] ? $createResult['newProtectionId'] : null,
                'created' => $createResult['success'],
                'error' => $createResult['success'] ? null : $createResult['error']
            ];
        }
    }
    
    if ($dryRun) {
        $result['wouldRestore']['wealthProtection'] = $restoredProtection;
        $result['wouldRestore']['wealthProtection_count'] = count($restoredProtection);
    } else {
        $result['restored']['wealthProtection'] = $restoredProtection;
        $result['restored']['wealthProtection_count'] = count($restoredProtection);
    }
} else {
    if ($dryRun) {
        $result['wouldRestore']['wealthProtection'] = [];
        $result['wouldRestore']['wealthProtection_count'] = 0;
    } else {
        $result['restored']['wealthProtection'] = [];
        $result['restored']['wealthProtection_count'] = 0;
    }
}

// Step 8: Restore Wealth Transfer (Category 161)
$transferDetailsResult = getSnapshotDetails($snapshotId, 161);

if ($transferDetailsResult['success'] && !empty($transferDetailsResult['data'])) {
    $restoredTransfer = [];
    
    foreach ($transferDetailsResult['data'] as $snapshotTransfer) {
        $transferTitle = isset($snapshotTransfer['title']) ? $snapshotTransfer['title'] : 'Restored Transfer';
        
        if ($dryRun) {
            $restoredTransfer[] = [
                'title' => $transferTitle,
                'snapshotTransferId' => $snapshotTransfer['id'],
                'wouldBeCreated' => true
            ];
        } else {
            $createResult = createWealthTransferFromSnapshot($contactId, $snapshotTransfer);
            
            $restoredTransfer[] = [
                'title' => $transferTitle,
                'snapshotTransferId' => $snapshotTransfer['id'],
                'newTransferId' => $createResult['success'] ? $createResult['newTransferId'] : null,
                'created' => $createResult['success'],
                'error' => $createResult['success'] ? null : $createResult['error']
            ];
        }
    }
    
    if ($dryRun) {
        $result['wouldRestore']['wealthTransfer'] = $restoredTransfer;
        $result['wouldRestore']['wealthTransfer_count'] = count($restoredTransfer);
    } else {
        $result['restored']['wealthTransfer'] = $restoredTransfer;
        $result['restored']['wealthTransfer_count'] = count($restoredTransfer);
    }
} else {
    if ($dryRun) {
        $result['wouldRestore']['wealthTransfer'] = [];
        $result['wouldRestore']['wealthTransfer_count'] = 0;
    } else {
        $result['restored']['wealthTransfer'] = [];
        $result['restored']['wealthTransfer_count'] = 0;
    }
}

// Return the result
echo json_encode($result, JSON_PRETTY_PRINT);

?>