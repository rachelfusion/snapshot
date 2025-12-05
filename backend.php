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

header('Content-Type: application/json');

// Define the callAPI function
function callAPI($url, $body) {
    // Initialize cURL session
    $ch = curl_init();

    // Set cURL options for the POST request
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_POST, true); // This is a POST request
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); // Send the data in JSON format

    // Execute the request and capture the response
    $response = curl_exec($ch);

    // Check for any cURL errors
    if(curl_errno($ch)) {
        echo 'cURL Error: ' . curl_error($ch);
    } else {
        // Decode and return the JSON response
        return json_decode($response, true);
    }

    // Close cURL session
    curl_close($ch);
}

// Get contactId from the URL query parameter
// Step 1: Get `key` from URL
$key = isset($_GET['key']) ? $_GET['key'] : null;

if (empty($key)) {
    echo json_encode(['error' => 'No key provided in URL']);
    exit;
}

// Step 2: Query Bitrix API to get the contact ID
$webhookUrl = "https://wva.bitrix24.com/rest/1281/u94oqerr43vulxpf/crm.contact.list.json";

$postData = [
    'filter' => ['UF_CRM_1744274235662' => $key],
    'select' => ['ID']
];

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $webhookUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));

$response = curl_exec($ch);
curl_close($ch);

$result = json_decode($response, true);

// Step 3: Extract contact ID from API response
if (!isset($result['result'][0]['ID'])) {
    echo json_encode(['error' => 'Contact ID not found for provided key']);
    exit;
}

$contactId = $result['result'][0]['ID'];


// Check if contactId is provided in the URL
if ($contactId === null) {
    echo "Error: contactId is missing from the URL.";
    exit; // Stop the script if contactId is not provided
}

// API endpoint for snapshot and cashflows
$getSnapshotUrl = 'https://wva.bitrix24.com/rest/1281/u94oqerr43vulxpf/crm.item.list';

// Data to send in the POST request for snapshot records
$getSnapshotBody = [
    "entityTypeId" => 1044, // replace with your actual entityTypeId
    "filter" => [
        "contactId" => $contactId, // Use the dynamic contactId from URL
        "categoryId" => 121  // replace with the actual category ID
    ]
];

// Call the API using the callAPI function for snapshot data
$snapshotResponse = callAPI($getSnapshotUrl, $getSnapshotBody);

// Check if the response contains the expected data
if (isset($snapshotResponse['result']['items']) && !empty($snapshotResponse['result']['items'])) {
    $snapshots = []; // Initialize an array to store the snapshot records

    // Loop through and extract snapshot data
    foreach ($snapshotResponse['result']['items'] as $snapshot) {
        // Initialize asset, liability, and cashflow data arrays
        $assets = [];
        $liabilities = [];
        $cashflows = [];

        // Fetch asset data using snapshot's snapshotID
        $getAssetBody = [
            "entityTypeId" => 1044, // replace with the actual SPA entityTypeId
            "filter" => [
                "categoryId" => 123,
                "ufCrm51_1743695512118" => $snapshot['id'] // use snapshotID as filter
            ]
        ];

        // Call the API for asset records using the snapshotID
        $assetResponse = callAPI($getSnapshotUrl, $getAssetBody);

        // Check if the asset response contains items
        if (isset($assetResponse['result']['items']) && !empty($assetResponse['result']['items'])) {
            // Loop through and get asset details
            foreach ($assetResponse['result']['items'] as $asset) {
                $assets[] = [
                    'assetTitle'   => $asset['title'], // Asset title
                    'assetValue'   => isset($asset['ufCrm51_1744107137']) ? $asset['ufCrm51_1744107137'] : 'N/A' // Asset value
                ];
            }
        }

        // Fetch liability data using snapshot's snapshotID
        $getLiabilityBody = [
            "entityTypeId" => 1044, // replace with the actual SPA entityTypeId
            "filter" => [
                "categoryId" => 125, // categoryId for liabilities
                "ufCrm51_1743695512118" => $snapshot['id'] // use snapshotID as filter
            ]
        ];

        // Call the API for liability records using the snapshotID
        $liabilityResponse = callAPI($getSnapshotUrl, $getLiabilityBody);

        // Check if the liability response contains items
        if (isset($liabilityResponse['result']['items']) && !empty($liabilityResponse['result']['items'])) {
            // Loop through and get liability details
            foreach ($liabilityResponse['result']['items'] as $liability) {
                $liabilities[] = [
                    'liabilityTitle'   => $liability['title'], // Liability title
                    'liabilityValue'   => isset($liability['ufCrm51_1744107151']) ? $liability['ufCrm51_1744107151'] : 'N/A' // Liability value
                ];
            }
        }

        // Fetch cashflow data using snapshot's snapshotID
        $getCashflowBody = [
            "entityTypeId" => 1044, // replace with the actual SPA entityTypeId
            "filter" => [
                "categoryId" => 127, // categoryId for cashflows
                "ufCrm51_1743695512118" => $snapshot['id'] // use snapshotID as filter
            ]
        ];

        // Call the API for cashflow records using the snapshotID
        $cashflowResponse = callAPI($getSnapshotUrl, $getCashflowBody);

        // Check if the cashflow response contains items
        if (isset($cashflowResponse['result']['items']) && !empty($cashflowResponse['result']['items'])) {
            // Loop through and get cashflow details
            foreach ($cashflowResponse['result']['items'] as $cashflow) {
                // Initialize cashflow type
                $cashflowType = '';

                // Determine the cashflow type based on the available field
                if (!empty($cashflow['ufCrm51_1744107177'])) {
                    $cashflowType = 'Commitment';
                    $cashflowValue = $cashflow['ufCrm51_1744107177'];
                } elseif (!empty($cashflow['ufCrm51_1744107199'])) {
                    $cashflowType = 'Saving';
                    $cashflowValue = $cashflow['ufCrm51_1744107199'];
                } elseif (!empty($cashflow['ufCrm51_1744107168'])) {
                    $cashflowType = 'Expenses';
                    $cashflowValue = $cashflow['ufCrm51_1744107168'];
                } elseif (!empty($cashflow['ufCrm51_1744107159'])) {
                    $cashflowType = 'Income';
                    $cashflowValue = $cashflow['ufCrm51_1744107159'];
                } else {
                    $cashflowType = 'N/A';
                    $cashflowValue = 'N/A';
                }

                // Add cashflow data to the array
                $cashflows[] = [
                    'cashflowTitle'   => $cashflow['title'], // Cashflow title
                    'cashflowType'    => $cashflowType,       // Cashflow type (Commitment, Saving, Expenses, Income)
                    'cashflowValue'   => $cashflowValue      // Cashflow value from the respective field
                ];
            }
        }

        // Add the snapshot and its related assets, liabilities, and cashflows to the snapshots array
        $snapshots[] = [
            'snapshotID'        => $snapshot['id'],
            'snapshotTitle'     => $snapshot['title'],
            'snapshotCreated'   => $snapshot['createdTime'],
            'totalAssets'       => isset($snapshot['ufCrm51_1744107137']) ? $snapshot['ufCrm51_1744107137'] : 'N/A',
            'totalLiabilities'  => isset($snapshot['ufCrm51_1744107151']) ? $snapshot['ufCrm51_1744107151'] : 'N/A',
            'totalIncome'       => isset($snapshot['ufCrm51_1744107159']) ? $snapshot['ufCrm51_1744107159'] : 'N/A',
            'totalExpenses'     => isset($snapshot['ufCrm51_1744107168']) ? $snapshot['ufCrm51_1744107168'] : 'N/A',
            'totalSavings'      => isset($snapshot['ufCrm51_1744107177']) ? $snapshot['ufCrm51_1744107177'] : 'N/A',
            'totalCommitments'  => isset($snapshot['ufCrm51_1744107199']) ? $snapshot['ufCrm51_1744107199'] : 'N/A',
            'assets'            => $assets, // Store the assets in the snapshot
            'liabilities'       => $liabilities, // Store the liabilities in the snapshot
            'cashflows'         => $cashflows // Store the cashflows in the snapshot
        ];
    }

    // Print the entire snapshots array
        //echo "<pre>";
        //print_r($snapshots);  // This will print the entire $snapshots array in a readable format
        //echo "</pre>";
        
    echo json_encode($snapshots);

} else {
    echo "No snapshot records found or API error.";
}

?>
