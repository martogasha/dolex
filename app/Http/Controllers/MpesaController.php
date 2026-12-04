<?php

namespace App\Http\Controllers;

use App\Exceptions\Controller;
use App\Models\Invoice;
use App\Models\Mpesa;
use App\Models\Logging;
use App\Models\Payment;
use App\Models\User;
use App\Models\Mik;
use App\Models\Hotspot;
use App\Models\Duplicate;
use App\Models\Hotspotmpesa;
use App\Models\Hotlogs;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RouterOS\Client;
use RouterOS\Query;
use RouterOS\Config;
use App\Models\Cache;
use Illuminate\Support\Facades\Http;

class MpesaController extends Controller
{
    public function index(){
        if (\Illuminate\Support\Facades\Auth::check()){
            $mpesas = Mpesa::where('id','>',0)->orderByDesc('id')->get();
            $currentMonth = date('m');
            $currentYear = date('Y');
            $total = Mpesa::where('currentMonth',$currentMonth)->where('currentYear',$currentYear)->sum('amount');
            $mikrotiks = Mik::all();
            return view('admin.mpesa',[
                'mpesas'=>$mpesas,
                'total'=>$total,
                'mikrotiks'=>$mikrotiks
            ]);
        }
        else{
            return redirect(url('login'));
        }

    }
    public function subscribe(){
//YOU MPESA API KEYS
        $consumerKey = "WIkdNNYjSi9HTUS6XfUWIuKMF8oBWNQVbZuwSDH3XVGEg1PD"; //Fill with your app Consumer Key
        $consumerSecret = "BBlAaCCd85wlp47e6uQHX7ntlGT3nGYW9X0uVjJDmVHKyCa8sWITueYcNaDfc9ip"; //Fill with your app Consumer Secret
//ACCESS TOKEN URL
        $access_token_url = 'https://api.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials';
        $headers = ['Content-Type:application/json; charset=utf8'];
        $curl = curl_init($access_token_url);
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, TRUE);
        curl_setopt($curl, CURLOPT_HEADER, FALSE);
        curl_setopt($curl, CURLOPT_USERPWD, $consumerKey . ':' . $consumerSecret);
        $result = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $result = json_decode($result);
        $access_token = $result->access_token;
        Log::info($access_token);
        $registerurl = 'https://api.safaricom.co.ke/mpesa/c2b/v2/registerurl';
        $BusinessShortCode = '4320849';
        $confirmationUrl = 'https://dolextechnologies.co.ke/api/storeWebhookHotspot';
        $validationUrl = 'https://dolextechnologies.co.ke/api/authenticate/Two';
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $registerurl);
        curl_setopt($curl, CURLOPT_HTTPHEADER, array(
            'Content-Type:application/json; charset=utf8',
            'Authorization:Bearer ' . $access_token
        ));
        $data = array(
            'ShortCode' => $BusinessShortCode,
            'ResponseType' => 'Completed',
            'ConfirmationURL' => $confirmationUrl,
            'ValidationURL' => $validationUrl
        );
        $data_string = json_encode($data);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $data_string);
        echo $curl_response = curl_exec($curl);


    }
    public function storeWebhooks(Request $request)
    {
        $dateFormats = $request->TransTime;
        $dateFormat = Carbon::parse($dateFormats);
        $dateNow = Carbon::now();
        $currentMonth = date('m');
        $currentYear = date('Y');
        $accountNumber = $request->BillRefNumber;
        $phone = $request->BillRefNumber;
        $pattern = '/^(\+?\d{1,4}[- ]?)?\d{10}$/'; 

        if (preg_match($pattern, $phone)) {
                        // String is the correct phone format
                        Log::info('hotspot');
                         $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $request->TransTime,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $request->BillRefNumber,
                            'amount' => $request->TransAmount,
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            'tillNumber' =>$request->BusinessShortCode,

                        ]);
                        $getHotspot = Hotspot::where('phone',$request->BillRefNumber)->first();
                        $createlog = Hotlogs::create([
                            'amount' => $createPayment->amount,
                            'hotspot_id' => $createPayment->phone,
                            'reason' => 2,
                            'status' => 1,
                            'date' => $dateNow,                           

                        ]);
                        $updateHotspot = Hotspot::where('id',$getHotspot->id)->update(['status' => 1]);
                        try {
                        // 2. Initialize the MikroTik API Client
                        $client = new Client([
                            'host' => '10.50.0.2',
                            'user' => 'admin',
                            'pass' => '123456',
                            'port' => 8728,
                        ]);

                        // 3. Build the query payload targeting /ip/hotspot/user/add
                        $query = new Query('/ip/hotspot/user/add');
                        $query->equal('name', $getHotspot->phone);
                        $query->equal('password', $getHotspot->phone);
                        
                        
                        if (!empty($validated['profile'])) {
                            $query->equal('profile', $validated['profile']);
                        }
                        
                        if (!empty($validated['comment'])) {
                            $query->equal('comment', $validated['comment']);
                        }

                        // 4. Send the request and read the response
                        $response = $client->query($query)->read();

                        // Check if MikroTik returned an error array
                        if (isset($response['after']['message'])) {
                            Log::info('user may already exist');
                           
                        }

                            Log::info('Hotspot user successfully created on MikroTik.');
                    

                    } catch (\Exception $e) {
                        Log::info('Failed to add hotspot user');
                         $cache = Cache::create([
                                'user_id' => $getHotspot->id,
                                'status' => 50,
                            ]);
                    }

                    try {
                        // 2. MikroTik Connection Details
                    $config = [
                            'host' => '10.50.0.2',
                            'user' => 'admin',
                            'pass' => '123456',
                            'port' => 8728,
                    ];

                    
                        $client = new Client($config);

                        // 3. Build the Hotspot Active Login Query
                        $query = (new Query('/ip/hotspot/active/login'))
                            ->equal('user', $getHotspot->phone)
                            ->equal('password', $getHotspot->phone)
                            ->equal('mac-address', $getHotspot->mac)
                            ->equal('ip', $getHotspot->ip);

                        // 4. Send Query to RouterOS
                        $response = $client->query($query)->read();

                        $createlog = Hotlogs::create([
                            'amount' => $createPayment->amount,
                            'hotspot_id' => $createPayment->phone,
                            'reason' => 3,
                            'status' => 1,
                            'date' => $dateNow,                           

                        ]);
                    Log::info('Hotspot user login in');


                    } catch (\Exception $e) {
                        Log::info('Failed to login hotspot user');
                       $cache = Cache::create([
                                'user_id' => $getHotspot->id,
                                'status' => 51,
                            ]);
                    }
        
            
            }
            else{
                Log::info('First Paybill');
    if (Mpesa::where('reference', $request->TransID)->exists()) {
    Log::info('Mpesa Exists');
    }
    else{
        Log::info('Mpesa Doesnt Exists');
        $dateFormats = $request->TransTime;
        $dateFormat = Carbon::parse($dateFormats);
        $dateNow = Carbon::now();
        $currentMonth = date('m');
        $currentYear = date('Y');
        $accountNumber = $request->BillRefNumber;
        $cleanedAccountNumber = str_replace(' ', '', $accountNumber);
            $getUserIdentification = User::where('phone',$cleanedAccountNumber)->first();
            $getInvoice = null;
            if($getUserIdentification){
                            if($getUserIdentification->invoice === 0){
                $getInvoice = Invoice::where('user_id', $getUserIdentification->id)->first();
                        $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $getUserIdentification->first_name,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $getUserIdentification->phone,
                            'amount' => $request->TransAmount,
                            'invoice_id' => $getInvoice->id,
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            'tillNumber' =>$request->BusinessShortCode,

                        ]);

                        $createPay = Payment::create([
                            'user_id' => $getUserIdentification->id,
                            'invoice_id' => $getInvoice->id,
                            'reference' => $createPayment->reference,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                            'status' => 1,
                            'payment_method' => 'Mpesa',
                            'currentMonth' =>$currentMonth,
                        ]);
                          $createLog = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 0,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                        $currentBalance = $getUserIdentification->balance - $createPayment->amount;
                        $updateStatus = Invoice::where('user_id', $getUserIdentification->id)->update(['status' => 1]);
                        $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPay->date]);
                        $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                        $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                        $currentDate = $createPay->date;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = Carbon::parse($nextD)->endOfDay();
                        $dateFor = Carbon::parse($nextDate)->startOfDay();
                        $oneDayBefore = $dateFor->subDays(1);
                        $updateInvoiceMDate = Invoice::where('user_id', $getUserIdentification->id)->update(['one_day_before'=>$oneDayBefore]);
                        $updateDueDate = User::where('id', $getUserIdentification->id)->update(['due_date' => $nextDate]);
                        $updateUserInvoice = User::where('id', $getUserIdentification->id)->update(['invoice'=>null]);
                          try{
                                            $config = new Config([
                                                'host' => $getUserIdentification->mik->ip,
                                                'user' => $getUserIdentification->mik->user,
                                                'pass' => $getUserIdentification->mik->password,
                                                'port' => $getUserIdentification->mik->statusOne,
                                        ]);
                                        $client = new Client($config);
                                        $mikId = $getUserIdentification->mikrotik_id;

                                            // Create a query for the /ppp/profile/print command
                                        
                                            $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to enable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'no');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'false']);
                                                $createLogOne = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 1,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            
                                            
                                      
                                }
                                    catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('payment paid but no connection');
                                            $cache = Cache::create([
                                                'user_id' => $getUserIdentification->id,
                                                'status' => 1,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }

        


            }
            else{
                       if($getUserIdentification){
                $userDueDate = Carbon::parse($getUserIdentification->due_date);
                $getInvoice = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
            }
            
                
                if (!is_null($getInvoice)) {
                        $currentBal = 1500 - $request->TransAmount;
                        if($currentBal > 0){
                            $currentBalance = $currentBal;
                        }
                        else{
                            $currentBalance = 0;
                        }
                        $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $getUserIdentification->first_name,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $getUserIdentification->phone,
                            'amount' => $request->TransAmount,
                            'invoice_id' => $getInvoice->id,
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,

                        ]);
                        $createPay = Payment::create([
                            'user_id' => $getUserIdentification->id,
                            'invoice_id' => $getInvoice->id,
                            'reference' => $createPayment->reference,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                            'status' => 1,
                            'payment_method' => 'Mpesa',
                            'currentMonth' =>$currentMonth,
                        ]);
                          $createLog = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 0,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                        $updateInvoiceBalance = Invoice::where('id', $getInvoice->id)->update(['balance' => $currentBalance]);
                        $updateInvoicePaymentId = Invoice::where('id', $getInvoice->id)->update(['payment_id' => $createPay->id]);
                        $updateInvoiceMId = Invoice::where('id', $getInvoice->id)->update(['mpesa_id' => $createPayment->id]);
                        $updateInvoiceMAmount = Invoice::where('id', $getInvoice->id)->update(['mpesa_amount' => $createPayment->amount]);
                        $updateIBalance = Payment::where('id', $createPay->id)->update(['invoice_balance' => $currentBalance]);
                        $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                        $updateUserProfileAmount = User::where('id', $getUserIdentification->id)->update(['package_amount' => $createPayment->amount]);
                        $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPay->date]);
                        $getUser = User::where('mikrotik_id',$getUserIdentification->mikrotik_id)->value('dis_status');
                        if($getUser=='true'){
                        $currentDate = $createPay->date;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = $nextD->addDay();
                        }
                        else{
                        $currentDate = $userDueDate;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = $nextD->addDay();
                        }
                        
                        

                        $updateDueDate = User::where('id', $getUserIdentification->id)->update(['due_date' => $nextDate]);
                        $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                        $getInv = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
                        $dateForm = Carbon::parse($nextDate);
                        $twoDaysBefore = $dateForm->subDays(3);
                        
                        $updateInvoiceMessageDate = Invoice::where('id',$getInv->id)->update(['two_days_before'=>$twoDaysBefore]);
                        $dateFor = Carbon::parse($nextDate);
                        $oneDayBefore = $dateFor->subDays(1);
                        $updateInvoiceMDate = Invoice::where('id',$getInv->id)->update(['one_day_before'=>$oneDayBefore]);
                        if ($request->TransAmount >= 1500 || $request->TransAmount == 1 || $request->TransAmount == 2) {
                            $updateBal = Invoice::where('id', $getInv->id)->update(['usage_time' => 2147483647]);
                            $updateStatus = Invoice::where('id', $getInv->id)->update(['status' => 1]);
                               $getLatestInvoice = Invoice::where('id', $getInv->id)->first();
                                $getPreviousInvoices = Invoice::where('id','!=',$getLatestInvoice->id)->where('user_id',$getUserIdentification->id)->get();
                                foreach($getPreviousInvoices as $getPreviousInvoice){
                                    $updateInvoiceStatas = invoice::where('id',$getPreviousInvoice->id)->update(['statas'=>1]);
                                }
                                $getDuplicates = Duplicate::where('duplicate_id',$getUserIdentification->id)->get();
                                if(Duplicate::where('duplicate_id',$getUserIdentification->id)->exists()){
                                    Log::info('duplicate executing');

                                foreach($getDuplicates as $getDuplicate){

                                    try{
                                            $config = new Config([
                                                'host' => $getUserIdentification->mik->ip,
                                                'user' => $getUserIdentification->mik->user,
                                                'pass' => $getUserIdentification->mik->password,
                                                'port' => $getUserIdentification->mik->statusOne,
                                        ]);
                                        $client = new Client($config);
                                        $mikId = $getDuplicate->user->mikrotik_id;

                                            // Create a query for the /ppp/profile/print command
                                            $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to disable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'no');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'false']);
                                                $createLogOne = Logging::create([
                                                    'user_id' => $getDuplicate->user_id,
                                                    'reason' => 1,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            
                                            
                                        
                                        }
                                            catch (\Exception $e) {
                                                    // 5. Handle any connection or API errors
                                                    Log::info('payment paid but no connection');
                                                    $cache = Cache::create([
                                                        'user_id' => $getDuplicate->user_id,
                                                        'status' => 1,
                                                    ]);
                                                    return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                                }

                                    }
                                    try{
                                            $config = new Config([
                                                'host' => $getUserIdentification->mik->ip,
                                                'user' => $getUserIdentification->mik->user,
                                                'pass' => $getUserIdentification->mik->password,
                                                'port' => $getUserIdentification->mik->statusOne,
                                        ]);
                                        $client = new Client($config);
                                        $mikId = $getUserIdentification->mikrotik_id;

                                            // Create a query for the /ppp/profile/print command
                                            $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to disable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'no');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'false']);
                                                $createLogOne = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 1,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            
                                            
                                        
                                        }
                                            catch (\Exception $e) {
                                                    // 5. Handle any connection or API errors
                                                    Log::info('payment paid but no connection');
                                                    $cache = Cache::create([
                                                        'user_id' => $getUserIdentification->id,
                                                        'status' => 1,
                                                    ]);
                                                    return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                                }

                                }
                                else{
                                        Log::info('no duplicate executing');
                               

                                        if($request->TransAmount>=1500 && $request->TransAmount < 2000){
                                            $bandwidth = '6MBPS';
                                        }
                                        if($request->TransAmount>=2000 && $request->TransAmount < 2500){
                                            $bandwidth = '8MBPS';
                                        }
                                        if($request->TransAmount>=2500 && $request->TransAmount < 3000){
                                            $bandwidth = '10MBPS';
                                        }
                                        if($request->TransAmount>=3000 && $request->TransAmount < 3500){
                                            $bandwidth = '12MBPS';
                                        }
                                        if($request->TransAmount>=3500 && $request->TransAmount < 4000){
                                            $bandwidth = '14MBPS';
                                        }
                                        if($request->TransAmount>=4000 && $request->TransAmount < 4500){
                                            $bandwidth = '16MBPS';
                                        }
                                        if($request->TransAmount>=4500 && $request->TransAmount < 5000){
                                            $bandwidth = '18MBPS';
                                        }
                                        if($request->TransAmount>=5000 && $request->TransAmount > 5000){
                                            $bandwidth = '20MBPS';
                                        }
                                        if($request->TransAmount==1){
                                            $bandwidth = '6MBPS';
                                        }
                                        if($request->TransAmount==2){
                                            $bandwidth = '8MBPS';
                                        }
                                $updateUserProfile = User::where('id', $getUserIdentification->id)->update(['last_name' => $bandwidth]);
                                
                                // Get the MikroTik API client using the configured facade
                            try{
                                            $config = new Config([
                                                'host' => $getUserIdentification->mik->ip,
                                                'user' => $getUserIdentification->mik->user,
                                                'pass' => $getUserIdentification->mik->password,
                                                'port' => $getUserIdentification->mik->statusOne,
                                        ]);
                                        $client = new Client($config);
                                        $mikId = $getUserIdentification->mikrotik_id;

                                            // Create a query for the /ppp/profile/print command
                                            $getUser = User::where('mikrotik_id',$getUserIdentification->mikrotik_id)->value('dis_status');
                                            if($getUser=='true'){
                                            $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to disable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'no');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'false']);
                                                $createLogOne = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 1,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            
                                            }
                                        
                                }
                                    catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('payment paid but no connection');
                                            $cache = Cache::create([
                                                'user_id' => $getUserIdentification->id,
                                                'status' => 1,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }
                                            
                                        try {
                                                    // Get the MikroTik API client using the configured facade
                                                    $config = new Config([
                                                        'host' => $getUserIdentification->mik->ip,
                                                        'user' => $getUserIdentification->mik->user,
                                                        'pass' => $getUserIdentification->mik->password,
                                                        'port' => $getUserIdentification->mik->statusOne,
                                                ]);
                                                $client = new Client($config);
                                                $query = (new Query('/ppp/secret/print'))->where('.id', $getUserIdentification->mikrotik_id);
                                                $secrets = $client->query($query)->read();
                                                // $secrets will be an array containing the user's details if found.
                                                
                                                if (!empty($secrets)) {
                                                $secretId = $secrets[0]['.id']; // Get the ID of the first matching user

                                                $updateQuery = (new Query('/ppp/secret/set'))
                                                    ->equal('.id', $secretId)
                                                    ->equal('profile', $bandwidth); // Change the assigned profile
                                                    // ->equal('comment', 'Updated by Laravel'); // Add or change comments

                                                $client->query($updateQuery)->read(); // Execute the update
                                                
                                            }
                                    
                                                    
                                            
                                        

                                        } catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('Paid but profile not updated');
                                            $cache = Cache::create([
                                                'user_id' => $getUser->id,
                                                'status' => 3,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }

                                }
                         
                                                                            

                        } else {

                            if ($getInv->balance < 0) {
                                Log::info('Paid less');
                                dd('paid less');
                                $updateBal = Invoice::where('id', $getInv->id)->update(['usage_time' => 2147483647]);
                                $updateStatus = Invoice::where('id', $getInv->id)->update(['status' => 1]);
                                $getIn = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
                                $getI = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                if ($getIn) {
                                    $currentBal = $getIn->balance + $getI->balance;
                                    $createPay1 = Payment::create([
                                        'user_id' => $getUserIdentification->id,
                                        'invoice_id' => $getIn->id,
                                        'reference' => $request->reference,
                                        'date' => $dateFormat,
                                        'amount' => $getI->balance * -1,
                                        'status' => 1,
                                        'payment_method' => 'Mpesa',

                                    ]);
                                    $updateB = Invoice::where('id', $getIn->id)->where('status', 0)->update(['balance' => $currentBal]);
                                    $updateIB = Payment::where('invoice_id', $getIn->id)->where('id', $createPay1->id)->update(['invoice_balance' => $currentBal]);
                                    $updateInvoicePayment = Invoice::where('id', $getIn->id)->where('status', 0)->update(['payment_id' => $createPay1->id]);
                                    $updateC = Invoice::where('id', $getIn->id)->where('status', 0)->update(['mpesa_amount' => -($getI->balance)]);
                                    $updateUserA = User::where('id', $getIn->user_id)->update(['amount' => $createPay1->amount]);
                                    $updateUserD = User::where('id', $getIn->user_id)->update(['payment_date' => $createPay1->date]);
                                    $userBal = Invoice::where('user_id', $getIn->user_id)->where('status', 0)->sum('balance');
                                    $updateUserBal = User::where('id', $getIn->user_id)->update(['balance' => $userBal]);
                                    $updateB = Invoice::where('id', $getI->id)->update(['balance' => 0]);
                                    $getMinUs1 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                    $getIn1 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs1)->first();
                                    if ($getIn1->balance == 0) {
                                        $updateCashA = Invoice::where('id', $getIn->id)->where('status', 0)->update(['mpesa_id' => $createPay->id]);
                                        $updateBal = Invoice::where('id', $getIn1->id)->update(['usage_time' => 2147483647]);
                                        $updateStatus = Invoice::where('id', $getIn1->id)->update(['status' => 1]);
                                    } else {
                                        if ($getIn1->balance < 0) {
                                            $updateBal = Invoice::where('id', $getIn1->id)->update(['usage_time' => 2147483647]);
                                            $updateStatus = Invoice::where('id', $getIn1->id)->update(['status' => 1]);
                                            $getMinUs2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                            $getIn2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs2)->first();
                                            $getI2 = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                            if ($getIn2) {
                                                $currentBal1 = $getIn2->balance + $getI2->balance;
                                                $createP = Payment::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'invoice_id' => $getIn2->id,
                                                    'reference' => $request->reference,
                                                    'date' => $dateFormat,
                                                    'amount' => $getI2->balance * -1,
                                                    'status' => 1,
                                                    'payment_method' => 'Mpesa',
                                                ]);
                                                $updateB2 = Invoice::where('id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['balance' => $currentBal1]);
                                                $updateIB2 = Payment::where('invoice_id', $getIn2->id)->where('id', $createP->id)->update(['invoice_balance' => $currentBal1]);
                                                $updateC2 = Invoice::where('user_id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['mpesa_amount' => -($getI2->balance)]);
                                                $updatePaymentId = Invoice::where('user_id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['payment_id' => $createP->id]);
                                                $updateUserA2 = User::where('id', $getIn2->user_id)->update(['amount' => $createP->amount]);
                                                $updateUserD2 = User::where('id', $getIn2->user_id)->update(['payment_date' => $createP->date]);
                                                $userBal1 = Invoice::where('user_id', $getIn2->user_id)->where('status', 0)->sum('balance');
                                                $updateUserBal1 = User::where('id', $getIn2->user_id)->update(['balance' => $userBal1]);
                                                $updateB2 = Invoice::where('id', $getI2->id)->update(['balance' => 0]);
                                                $getMinUs2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                                $getIn2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs2)->first();
                                                if ($getIn2->balance == 0) {
                                                    $updateBal = Invoice::where('id', $getIn2->id)->update(['usage_time' => 2147483647]);
                                                    $updateStatus = Invoice::where('id', $getIn2->id)->update(['status' => 1]);
                                                } else {
                                                    if ($getIn2->balance < 0) {
                                                        $updateBal = Invoice::where('id', $getIn2->id)->update(['usage_time' => 2147483647]);
                                                        $updateStatus = Invoice::where('id', $getIn2->id)->update(['status' => 1]);
                                                        $getMinUs3 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                                        $getIn3 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs3)->first();
                                                        $getI3 = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                                        if ($getIn3) {
                                                            $currentBal2 = $getIn3->balance + $getI3->balance;
                                                            $createP1 = Payment::create([
                                                                'invoice_id' => $getIn3->id,
                                                                'user_id' => $getUserIdentification->id,
                                                                'reference' => $request->reference,
                                                                'date' => $dateFormat,
                                                                'amount' => $getI3->balance * -1,
                                                                'status' => 1,
                                                                'payment_method' => 'Mpesa',
                                                                'currentMonth' =>$currentMonth,
                                                            ]);
                                                            $updateB2 = Invoice::where('id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['balance' => $currentBal2]);
                                                            $updateIB2 = Payment::where('invoice_id', $getIn3->id)->where('id', $createP1->id)->update(['invoice_balance' => $currentBal2]);
                                                            $updateCashA2 = Invoice::where('id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['payment_id' => $createP1->id]);
                                                            $updateC2 = Invoice::where('user_id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['mpesa_amount' => -($getI3->balance)]);
                                                            $updateUserA2 = User::where('id', $getIn3->user_id)->update(['amount' => $createP1->amount]);
                                                            $updateUserD2 = User::where('id', $getIn3->user_id)->update(['payment_date' => $createP1->date]);
                                                            $userBal1 = Invoice::where('user_id', $getIn3->user_id)->where('status', 0)->sum('balance');
                                                            $updateUserBal1 = User::where('id', $getIn3->user_id)->update(['balance' => $userBal1]);
                                                            $updateB2 = Invoice::where('id', $getI3->id)->update(['balance' => 0]);
                                                        } else {
                                                            $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI3->balance]);

                                                        }
                                                    }

                                                }
                                            } else {
                                                $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI2->balance]);

                                            }

                                        }

                                    }
                                } else {
                                    $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI->balance]);

                                }

                            }

                        }

                }
                else {
                            $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $cleanedAccountNumber,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $cleanedAccountNumber,
                            'amount' => $request->TransAmount,
                            
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            ]);
                            

                            if($getUserIdentification){
                            $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                            $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPayment->originationTime]);
                            $getUser = User::find($getUserIdentification->id);
                            $getBalance = $getUser->balance;
                            $currentBalance = $getUser->balance - $request->TransAmount;
                            $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                            
                            $getMessageDate = Invoice::where('user_id', $getUserIdentification->id)->where('statas',0)->first();
                            $dateFor = Carbon::parse($getMessageDate->two_days_before);
                            $addMonth = $dateFor->addMonth();
                            $dateForm = Carbon::parse($getMessageDate->one_day_before);
                            $addOneMonth = $dateForm->addMonth();
                            $updateInvoice = Invoice::where('id', $getMessageDate->id)->update([
                                                    'two_days_before' => $addMonth,
                                                    'one_day_before' => $addOneMonth,
                                                ]);
                            }
                            // $getUserBalance = User::where('id', $getUserIdentification->id)->value('balance');
                            // $getUserPackageAmount = User::where('id', $getUserIdentification->id)->value('package_amount');
                            // $differenceBtwnPackageAmountandBalance = $getUserPackageAmount - $getUserPackageAmount ;
                            // if($getUserBalance){

                            // }
                            $updateMessagePaidTwo = Invoice::where('user_id', $getUserIdentification->id)->update([
                                'two_days_before_status' => 1,
                                'due_date_status' => 1,
                                ]);
                            $createLogEleven = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 11,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                     


                }
                
            }


            }
            else{
                            $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $cleanedAccountNumber,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $cleanedAccountNumber,
                            'amount' => $request->TransAmount,
                            
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            'tillNumber' =>$request->BusinessShortCode,
                            ]);
                            

               

            }
    }
     


            }
        
    }

        public function storeWebhookOne(Request $request)
    {
        Log::info('Second Paybill');
        
      $dateFormats = $request->TransTime;
        $dateFormat = Carbon::parse($dateFormats);
        $dateNow = Carbon::now();
        $currentMonth = date('m');
        $currentYear = date('Y');
        $accountNumber = $request->BillRefNumber;
        $cleanedAccountNumber = str_replace(' ', '', $accountNumber);
            $getUserIdentification = User::where('phone',$cleanedAccountNumber)->first();
            $getInvoice = null;
            if($getUserIdentification){
                            if($getUserIdentification->invoice === 0){
                $getInvoice = Invoice::where('user_id', $getUserIdentification->id)->first();
                        $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $getUserIdentification->first_name,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $getUserIdentification->phone,
                            'amount' => $request->TransAmount,
                            'invoice_id' => $getInvoice->id,
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            'tillNumber' =>$request->BusinessShortCode,

                        ]);
                                dd('ok');

                        $createPay = Payment::create([
                            'user_id' => $getUserIdentification->id,
                            'invoice_id' => $getInvoice->id,
                            'reference' => $createPayment->reference,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                            'status' => 1,
                            'payment_method' => 'Mpesa',
                            'currentMonth' =>$currentMonth,
                        ]);
                          $createLog = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 0,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                        $currentBalance = $getUserIdentification->balance - $createPayment->amount;
                        $updateStatus = Invoice::where('user_id', $getUserIdentification->id)->update(['status' => 1]);
                        $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPay->date]);
                        $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                        $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                        $currentDate = $createPay->date;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = Carbon::parse($nextD)->endOfDay();
                        $dateFor = Carbon::parse($nextDate)->startOfDay();
                        $oneDayBefore = $dateFor->subDays(1);
                        $updateInvoiceMDate = Invoice::where('user_id', $getUserIdentification->id)->update(['one_day_before'=>$oneDayBefore]);
                        $updateDueDate = User::where('id', $getUserIdentification->id)->update(['due_date' => $nextDate]);
                        $updateUserInvoice = User::where('id', $getUserIdentification->id)->update(['invoice'=>null]);
                          try{
                                            $config = new Config([
                                                'host' => $getUserIdentification->mik->ip,
                                                'user' => $getUserIdentification->mik->user,
                                                'pass' => $getUserIdentification->mik->password,
                                                'port' => 8728,
                                        ]);
                                        $client = new Client($config);
                                        $mikId = $getUserIdentification->mikrotik_id;

                                            // Create a query for the /ppp/profile/print command
                                        
                                            $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to enable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'no');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'false']);
                                                $createLogOne = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 1,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            
                                            
                                      
                                }
                                    catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('payment paid but no connection');
                                            $cache = Cache::create([
                                                'user_id' => $getUserIdentification->id,
                                                'status' => 1,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }

        


            }
            else{
                       if($getUserIdentification){
                $userDueDate = Carbon::parse($getUserIdentification->due_date);
                $getInvoice = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
            }
            
                
                if (!is_null($getInvoice)) {
                        $currentBal = 1500 - $request->TransAmount;
                        if($currentBal > 0){
                            $currentBalance = $currentBal;
                        }
                        else{
                            $currentBalance = 0;
                        }
                        $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $getUserIdentification->first_name,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $getUserIdentification->phone,
                            'amount' => $request->TransAmount,
                            'invoice_id' => $getInvoice->id,
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,

                        ]);
                        $createPay = Payment::create([
                            'user_id' => $getUserIdentification->id,
                            'invoice_id' => $getInvoice->id,
                            'reference' => $createPayment->reference,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                            'status' => 1,
                            'payment_method' => 'Mpesa',
                            'currentMonth' =>$currentMonth,
                        ]);
                          $createLog = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 0,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                        $updateInvoiceBalance = Invoice::where('id', $getInvoice->id)->update(['balance' => $currentBalance]);
                        $updateInvoicePaymentId = Invoice::where('id', $getInvoice->id)->update(['payment_id' => $createPay->id]);
                        $updateInvoiceMId = Invoice::where('id', $getInvoice->id)->update(['mpesa_id' => $createPayment->id]);
                        $updateInvoiceMAmount = Invoice::where('id', $getInvoice->id)->update(['mpesa_amount' => $createPayment->amount]);
                        $updateIBalance = Payment::where('id', $createPay->id)->update(['invoice_balance' => $currentBalance]);
                        $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                        $updateUserProfileAmount = User::where('id', $getUserIdentification->id)->update(['package_amount' => $createPayment->amount]);
                        $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPay->date]);
                        $getUser = User::where('mikrotik_id',$getUserIdentification->mikrotik_id)->value('dis_status');
                        if($getUser=='true'){
                        $currentDate = $createPay->date;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = $nextD->addDay();
                        }
                        else{
                        $currentDate = $userDueDate;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = $nextD->addDay();
                        }
                        
                        

                        $updateDueDate = User::where('id', $getUserIdentification->id)->update(['due_date' => $nextDate]);
                        $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                        $getInv = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
                        $dateForm = Carbon::parse($nextDate);
                        $twoDaysBefore = $dateForm->subDays(3);
                        
                        $updateInvoiceMessageDate = Invoice::where('id',$getInv->id)->update(['two_days_before'=>$twoDaysBefore]);
                        $dateFor = Carbon::parse($nextDate);
                        $oneDayBefore = $dateFor->subDays(1);
                        $updateInvoiceMDate = Invoice::where('id',$getInv->id)->update(['one_day_before'=>$oneDayBefore]);
                        if ($request->TransAmount >= 1500 || $request->TransAmount == 1 || $request->TransAmount == 2) {
                            $updateBal = Invoice::where('id', $getInv->id)->update(['usage_time' => 2147483647]);
                            $updateStatus = Invoice::where('id', $getInv->id)->update(['status' => 1]);
                               $getLatestInvoice = Invoice::where('id', $getInv->id)->first();
                                $getPreviousInvoices = Invoice::where('id','!=',$getLatestInvoice->id)->where('user_id',$getUserIdentification->id)->get();
                                foreach($getPreviousInvoices as $getPreviousInvoice){
                                    $updateInvoiceStatas = invoice::where('id',$getPreviousInvoice->id)->update(['statas'=>1]);
                                }
                                if($request->TransAmount>=1500 && $request->TransAmount < 2000){
                                    $bandwidth = '8MBPS';
                                }
                                if($request->TransAmount>=2000 && $request->TransAmount < 2500){
                                    $bandwidth = '15MBPS';
                                }
                                if($request->TransAmount>=2500 && $request->TransAmount < 3000){
                                    $bandwidth = '20MBPS';
                                }
                                if($request->TransAmount>=3000 && $request->TransAmount < 3500){
                                    $bandwidth = '30MBPS';
                                }
                                if($request->TransAmount>=9600 && $request->TransAmount < 10000){
                                    $bandwidth = '80MBPS';
                                }
                            
                                if($request->TransAmount==1){
                                    $bandwidth = '6MBPS';
                                }
                                if($request->TransAmount==2){
                                    $bandwidth = '8MBPS';
                                }
                                $updateUserProfile = User::where('id', $getUserIdentification->id)->update(['last_name' => $bandwidth]);
                                
                                // Get the MikroTik API client using the configured facade
                            try{
                                            $config = new Config([
                                                'host' => $getUserIdentification->mik->ip,
                                                'user' => $getUserIdentification->mik->user,
                                                'pass' => $getUserIdentification->mik->password,
                                                'port' => 8728,
                                        ]);
                                        $client = new Client($config);
                                        $mikId = $getUserIdentification->mikrotik_id;

                                            // Create a query for the /ppp/profile/print command
                                            $getUser = User::where('mikrotik_id',$getUserIdentification->mikrotik_id)->value('dis_status');
                                            if($getUser=='true'){
                                            $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to disable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'no');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'false']);
                                                $createLogOne = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 1,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            
                                            }
                                            else{
                                                $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to disable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'yes');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'true']);
                                             $createLogTwo = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 2,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            }
                                }
                                    catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('payment paid but no connection');
                                            $cache = Cache::create([
                                                'user_id' => $getUserIdentification->id,
                                                'status' => 1,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }
                                            
                                        try {
                                                    // Get the MikroTik API client using the configured facade
                                                    $config = new Config([
                                                        'host' => $getUserIdentification->mik->ip,
                                                        'user' => $getUserIdentification->mik->user,
                                                        'pass' => $getUserIdentification->mik->password,
                                                        'port' => 8728,
                                                ]);
                                                $client = new Client($config);
                                                $query = (new Query('/ppp/secret/print'))->where('.id', $getUserIdentification->mikrotik_id);
                                                $secrets = $client->query($query)->read();
                                                // $secrets will be an array containing the user's details if found.
                                                
                                                if (!empty($secrets)) {
                                                $secretId = $secrets[0]['.id']; // Get the ID of the first matching user

                                                $updateQuery = (new Query('/ppp/secret/set'))
                                                    ->equal('.id', $secretId)
                                                    ->equal('profile', $bandwidth); // Change the assigned profile
                                                    // ->equal('comment', 'Updated by Laravel'); // Add or change comments

                                                $client->query($updateQuery)->read(); // Execute the update
                                                
                                            }
                                    
                                                    
                                            
                                        

                                        } catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('Paid but profile not updated');
                                            $cache = Cache::create([
                                                'user_id' => $getUser->id,
                                                'status' => 3,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }
                                                                            

                        } else {

                            if ($getInv->balance < 0) {
                                Log::info('Paid less');
                                dd('paid less');
                                $updateBal = Invoice::where('id', $getInv->id)->update(['usage_time' => 2147483647]);
                                $updateStatus = Invoice::where('id', $getInv->id)->update(['status' => 1]);
                                $getIn = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
                                $getI = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                if ($getIn) {
                                    $currentBal = $getIn->balance + $getI->balance;
                                    $createPay1 = Payment::create([
                                        'user_id' => $getUserIdentification->id,
                                        'invoice_id' => $getIn->id,
                                        'reference' => $request->reference,
                                        'date' => $dateFormat,
                                        'amount' => $getI->balance * -1,
                                        'status' => 1,
                                        'payment_method' => 'Mpesa',

                                    ]);
                                    $updateB = Invoice::where('id', $getIn->id)->where('status', 0)->update(['balance' => $currentBal]);
                                    $updateIB = Payment::where('invoice_id', $getIn->id)->where('id', $createPay1->id)->update(['invoice_balance' => $currentBal]);
                                    $updateInvoicePayment = Invoice::where('id', $getIn->id)->where('status', 0)->update(['payment_id' => $createPay1->id]);
                                    $updateC = Invoice::where('id', $getIn->id)->where('status', 0)->update(['mpesa_amount' => -($getI->balance)]);
                                    $updateUserA = User::where('id', $getIn->user_id)->update(['amount' => $createPay1->amount]);
                                    $updateUserD = User::where('id', $getIn->user_id)->update(['payment_date' => $createPay1->date]);
                                    $userBal = Invoice::where('user_id', $getIn->user_id)->where('status', 0)->sum('balance');
                                    $updateUserBal = User::where('id', $getIn->user_id)->update(['balance' => $userBal]);
                                    $updateB = Invoice::where('id', $getI->id)->update(['balance' => 0]);
                                    $getMinUs1 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                    $getIn1 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs1)->first();
                                    if ($getIn1->balance == 0) {
                                        $updateCashA = Invoice::where('id', $getIn->id)->where('status', 0)->update(['mpesa_id' => $createPay->id]);
                                        $updateBal = Invoice::where('id', $getIn1->id)->update(['usage_time' => 2147483647]);
                                        $updateStatus = Invoice::where('id', $getIn1->id)->update(['status' => 1]);
                                    } else {
                                        if ($getIn1->balance < 0) {
                                            $updateBal = Invoice::where('id', $getIn1->id)->update(['usage_time' => 2147483647]);
                                            $updateStatus = Invoice::where('id', $getIn1->id)->update(['status' => 1]);
                                            $getMinUs2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                            $getIn2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs2)->first();
                                            $getI2 = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                            if ($getIn2) {
                                                $currentBal1 = $getIn2->balance + $getI2->balance;
                                                $createP = Payment::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'invoice_id' => $getIn2->id,
                                                    'reference' => $request->reference,
                                                    'date' => $dateFormat,
                                                    'amount' => $getI2->balance * -1,
                                                    'status' => 1,
                                                    'payment_method' => 'Mpesa',
                                                ]);
                                                $updateB2 = Invoice::where('id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['balance' => $currentBal1]);
                                                $updateIB2 = Payment::where('invoice_id', $getIn2->id)->where('id', $createP->id)->update(['invoice_balance' => $currentBal1]);
                                                $updateC2 = Invoice::where('user_id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['mpesa_amount' => -($getI2->balance)]);
                                                $updatePaymentId = Invoice::where('user_id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['payment_id' => $createP->id]);
                                                $updateUserA2 = User::where('id', $getIn2->user_id)->update(['amount' => $createP->amount]);
                                                $updateUserD2 = User::where('id', $getIn2->user_id)->update(['payment_date' => $createP->date]);
                                                $userBal1 = Invoice::where('user_id', $getIn2->user_id)->where('status', 0)->sum('balance');
                                                $updateUserBal1 = User::where('id', $getIn2->user_id)->update(['balance' => $userBal1]);
                                                $updateB2 = Invoice::where('id', $getI2->id)->update(['balance' => 0]);
                                                $getMinUs2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                                $getIn2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs2)->first();
                                                if ($getIn2->balance == 0) {
                                                    $updateBal = Invoice::where('id', $getIn2->id)->update(['usage_time' => 2147483647]);
                                                    $updateStatus = Invoice::where('id', $getIn2->id)->update(['status' => 1]);
                                                } else {
                                                    if ($getIn2->balance < 0) {
                                                        $updateBal = Invoice::where('id', $getIn2->id)->update(['usage_time' => 2147483647]);
                                                        $updateStatus = Invoice::where('id', $getIn2->id)->update(['status' => 1]);
                                                        $getMinUs3 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                                        $getIn3 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs3)->first();
                                                        $getI3 = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                                        if ($getIn3) {
                                                            $currentBal2 = $getIn3->balance + $getI3->balance;
                                                            $createP1 = Payment::create([
                                                                'invoice_id' => $getIn3->id,
                                                                'user_id' => $getUserIdentification->id,
                                                                'reference' => $request->reference,
                                                                'date' => $dateFormat,
                                                                'amount' => $getI3->balance * -1,
                                                                'status' => 1,
                                                                'payment_method' => 'Mpesa',
                                                                'currentMonth' =>$currentMonth,
                                                            ]);
                                                            $updateB2 = Invoice::where('id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['balance' => $currentBal2]);
                                                            $updateIB2 = Payment::where('invoice_id', $getIn3->id)->where('id', $createP1->id)->update(['invoice_balance' => $currentBal2]);
                                                            $updateCashA2 = Invoice::where('id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['payment_id' => $createP1->id]);
                                                            $updateC2 = Invoice::where('user_id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['mpesa_amount' => -($getI3->balance)]);
                                                            $updateUserA2 = User::where('id', $getIn3->user_id)->update(['amount' => $createP1->amount]);
                                                            $updateUserD2 = User::where('id', $getIn3->user_id)->update(['payment_date' => $createP1->date]);
                                                            $userBal1 = Invoice::where('user_id', $getIn3->user_id)->where('status', 0)->sum('balance');
                                                            $updateUserBal1 = User::where('id', $getIn3->user_id)->update(['balance' => $userBal1]);
                                                            $updateB2 = Invoice::where('id', $getI3->id)->update(['balance' => 0]);
                                                        } else {
                                                            $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI3->balance]);

                                                        }
                                                    }

                                                }
                                            } else {
                                                $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI2->balance]);

                                            }

                                        }

                                    }
                                } else {
                                    $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI->balance]);

                                }

                            }

                        }

                }
                else {
                            $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $cleanedAccountNumber,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $cleanedAccountNumber,
                            'amount' => $request->TransAmount,
                            
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            ]);
                            

                            if($getUserIdentification){
                            $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                            $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPayment->originationTime]);
                            $getUser = User::find($getUserIdentification->id);
                            $getBalance = $getUser->balance;
                            $currentBalance = $getUser->balance - $request->TransAmount;
                            $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                            
                            $getMessageDate = Invoice::where('user_id', $getUserIdentification->id)->where('statas',0)->first();
                            $dateFor = Carbon::parse($getMessageDate->two_days_before);
                            $addMonth = $dateFor->addMonth();
                            $dateForm = Carbon::parse($getMessageDate->one_day_before);
                            $addOneMonth = $dateForm->addMonth();
                            $updateInvoice = Invoice::where('id', $getMessageDate->id)->update([
                                                    'two_days_before' => $addMonth,
                                                    'one_day_before' => $addOneMonth,
                                                ]);
                            }
                            $updateMessagePaidTwo = Invoice::where('user_id', $getUserIdentification->id)->update([
                                'two_days_before_status' => 1,
                                'due_date_status' => 1,
                                ]);
                            $createLogEleven = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 11,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                     


                }
                
            }


            }
            else{
                            $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $cleanedAccountNumber,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $cleanedAccountNumber,
                            'amount' => $request->TransAmount,
                            
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            'tillNumber' =>$request->BusinessShortCode,
                            ]);
                            

               

            }

     

    }
    public function storeWebhookTwo(Request $request)
    {
        Log::info('Third Paybill');
        Log::info($request->all());
        
      $dateFormats = $request->TransTime;
        $dateFormat = Carbon::parse($dateFormats);
        $dateNow = Carbon::now();
        $currentMonth = date('m');
        $currentYear = date('Y');
        $accountNumber = $request->BillRefNumber;
        $cleanedAccountNumber = str_replace(' ', '', $accountNumber);
            $getUserIdentification = User::where('phone',$cleanedAccountNumber)->first();
            $getInvoice = null;
            if($getUserIdentification){
                            if($getUserIdentification->invoice === 0){
                $getInvoice = Invoice::where('user_id', $getUserIdentification->id)->first();
                        $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $getUserIdentification->first_name,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $getUserIdentification->phone,
                            'amount' => $request->TransAmount,
                            'invoice_id' => $getInvoice->id,
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            'tillNumber' =>$request->BusinessShortCode,

                        ]);
                                dd('ok');

                        $createPay = Payment::create([
                            'user_id' => $getUserIdentification->id,
                            'invoice_id' => $getInvoice->id,
                            'reference' => $createPayment->reference,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                            'status' => 1,
                            'payment_method' => 'Mpesa',
                            'currentMonth' =>$currentMonth,
                        ]);
                          $createLog = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 0,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                        $currentBalance = $getUserIdentification->balance - $createPayment->amount;
                        $updateStatus = Invoice::where('user_id', $getUserIdentification->id)->update(['status' => 1]);
                        $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPay->date]);
                        $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                        $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                        $currentDate = $createPay->date;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = Carbon::parse($nextD)->endOfDay();
                        $dateFor = Carbon::parse($nextDate)->startOfDay();
                        $oneDayBefore = $dateFor->subDays(1);
                        $updateInvoiceMDate = Invoice::where('user_id', $getUserIdentification->id)->update(['one_day_before'=>$oneDayBefore]);
                        $updateDueDate = User::where('id', $getUserIdentification->id)->update(['due_date' => $nextDate]);
                        $updateUserInvoice = User::where('id', $getUserIdentification->id)->update(['invoice'=>null]);
                          try{
                                            $config = new Config([
                                                'host' => $getUserIdentification->mik->ip,
                                                'user' => $getUserIdentification->mik->user,
                                                'pass' => $getUserIdentification->mik->password,
                                                'port' => 8728,
                                        ]);
                                        $client = new Client($config);
                                        $mikId = $getUserIdentification->mikrotik_id;

                                            // Create a query for the /ppp/profile/print command
                                        
                                            $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to enable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'no');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'false']);
                                                $createLogOne = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 1,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            
                                            
                                      
                                }
                                    catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('payment paid but no connection');
                                            $cache = Cache::create([
                                                'user_id' => $getUserIdentification->id,
                                                'status' => 1,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }

        


            }
            else{
                       if($getUserIdentification){
                $userDueDate = Carbon::parse($getUserIdentification->due_date);
                $getInvoice = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
            }
            
                
                if (!is_null($getInvoice)) {
                        $currentBal = 1500 - $request->TransAmount;
                        if($currentBal > 0){
                            $currentBalance = $currentBal;
                        }
                        else{
                            $currentBalance = 0;
                        }
                        $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $getUserIdentification->first_name,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $getUserIdentification->phone,
                            'amount' => $request->TransAmount,
                            'invoice_id' => $getInvoice->id,
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,

                        ]);
                        $createPay = Payment::create([
                            'user_id' => $getUserIdentification->id,
                            'invoice_id' => $getInvoice->id,
                            'reference' => $createPayment->reference,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                            'status' => 1,
                            'payment_method' => 'Mpesa',
                            'currentMonth' =>$currentMonth,
                        ]);
                          $createLog = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 0,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                        $updateInvoiceBalance = Invoice::where('id', $getInvoice->id)->update(['balance' => $currentBalance]);
                        $updateInvoicePaymentId = Invoice::where('id', $getInvoice->id)->update(['payment_id' => $createPay->id]);
                        $updateInvoiceMId = Invoice::where('id', $getInvoice->id)->update(['mpesa_id' => $createPayment->id]);
                        $updateInvoiceMAmount = Invoice::where('id', $getInvoice->id)->update(['mpesa_amount' => $createPayment->amount]);
                        $updateIBalance = Payment::where('id', $createPay->id)->update(['invoice_balance' => $currentBalance]);
                        $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                        $updateUserProfileAmount = User::where('id', $getUserIdentification->id)->update(['package_amount' => $createPayment->amount]);
                        $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPay->date]);
                        $getUser = User::where('mikrotik_id',$getUserIdentification->mikrotik_id)->value('dis_status');
                        if($getUser=='true'){
                        $currentDate = $createPay->date;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = $nextD->addDay();
                        }
                        else{
                        $currentDate = $userDueDate;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = $nextD->addDay();
                        }
                        
                        

                        $updateDueDate = User::where('id', $getUserIdentification->id)->update(['due_date' => $nextDate]);
                        $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                        $getInv = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
                        $dateForm = Carbon::parse($nextDate);
                        $twoDaysBefore = $dateForm->subDays(3);
                        
                        $updateInvoiceMessageDate = Invoice::where('id',$getInv->id)->update(['two_days_before'=>$twoDaysBefore]);
                        $dateFor = Carbon::parse($nextDate);
                        $oneDayBefore = $dateFor->subDays(1);
                        $updateInvoiceMDate = Invoice::where('id',$getInv->id)->update(['one_day_before'=>$oneDayBefore]);
                        if ($request->TransAmount >= 1500 || $request->TransAmount == 1 || $request->TransAmount == 2) {
                            $updateBal = Invoice::where('id', $getInv->id)->update(['usage_time' => 2147483647]);
                            $updateStatus = Invoice::where('id', $getInv->id)->update(['status' => 1]);
                               $getLatestInvoice = Invoice::where('id', $getInv->id)->first();
                                $getPreviousInvoices = Invoice::where('id','!=',$getLatestInvoice->id)->where('user_id',$getUserIdentification->id)->get();
                                foreach($getPreviousInvoices as $getPreviousInvoice){
                                    $updateInvoiceStatas = invoice::where('id',$getPreviousInvoice->id)->update(['statas'=>1]);
                                }
                                if($request->TransAmount>=1500 && $request->TransAmount < 2000){
                                    $bandwidth = '8MBPS';
                                }
                                if($request->TransAmount>=2000 && $request->TransAmount < 2500){
                                    $bandwidth = '15MBPS';
                                }
                                if($request->TransAmount>=2500 && $request->TransAmount < 3000){
                                    $bandwidth = '20MBPS';
                                }
                                if($request->TransAmount>=3000 && $request->TransAmount < 3500){
                                    $bandwidth = '30MBPS';
                                }
                                if($request->TransAmount>=9600 && $request->TransAmount < 10000){
                                    $bandwidth = '80MBPS';
                                }
                            
                                if($request->TransAmount==1){
                                    $bandwidth = '6MBPS';
                                }
                                if($request->TransAmount==2){
                                    $bandwidth = '8MBPS';
                                }
                                $updateUserProfile = User::where('id', $getUserIdentification->id)->update(['last_name' => $bandwidth]);
                                
                                // Get the MikroTik API client using the configured facade
                            try{
                                            $config = new Config([
                                                'host' => $getUserIdentification->mik->ip,
                                                'user' => $getUserIdentification->mik->user,
                                                'pass' => $getUserIdentification->mik->password,
                                                'port' => 8728,
                                        ]);
                                        $client = new Client($config);
                                        $mikId = $getUserIdentification->mikrotik_id;

                                            // Create a query for the /ppp/profile/print command
                                            $getUser = User::where('mikrotik_id',$getUserIdentification->mikrotik_id)->value('dis_status');
                                            if($getUser=='true'){
                                            $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to disable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'no');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'false']);
                                                $createLogOne = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 1,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            
                                            }
                                            else{
                                                $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to disable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'yes');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'true']);
                                             $createLogTwo = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 2,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            }
                                }
                                    catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('payment paid but no connection');
                                            $cache = Cache::create([
                                                'user_id' => $getUserIdentification->id,
                                                'status' => 1,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }
                                            
                                        try {
                                                    // Get the MikroTik API client using the configured facade
                                                    $config = new Config([
                                                        'host' => $getUserIdentification->mik->ip,
                                                        'user' => $getUserIdentification->mik->user,
                                                        'pass' => $getUserIdentification->mik->password,
                                                        'port' => 8728,
                                                ]);
                                                $client = new Client($config);
                                                $query = (new Query('/ppp/secret/print'))->where('.id', $getUserIdentification->mikrotik_id);
                                                $secrets = $client->query($query)->read();
                                                // $secrets will be an array containing the user's details if found.
                                                
                                                if (!empty($secrets)) {
                                                $secretId = $secrets[0]['.id']; // Get the ID of the first matching user

                                                $updateQuery = (new Query('/ppp/secret/set'))
                                                    ->equal('.id', $secretId)
                                                    ->equal('profile', $bandwidth); // Change the assigned profile
                                                    // ->equal('comment', 'Updated by Laravel'); // Add or change comments

                                                $client->query($updateQuery)->read(); // Execute the update
                                                
                                            }
                                    
                                                    
                                            
                                        

                                        } catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('Paid but profile not updated');
                                            $cache = Cache::create([
                                                'user_id' => $getUser->id,
                                                'status' => 3,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }
                                                                            

                        } else {

                            if ($getInv->balance < 0) {
                                Log::info('Paid less');
                                dd('paid less');
                                $updateBal = Invoice::where('id', $getInv->id)->update(['usage_time' => 2147483647]);
                                $updateStatus = Invoice::where('id', $getInv->id)->update(['status' => 1]);
                                $getIn = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
                                $getI = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                if ($getIn) {
                                    $currentBal = $getIn->balance + $getI->balance;
                                    $createPay1 = Payment::create([
                                        'user_id' => $getUserIdentification->id,
                                        'invoice_id' => $getIn->id,
                                        'reference' => $request->reference,
                                        'date' => $dateFormat,
                                        'amount' => $getI->balance * -1,
                                        'status' => 1,
                                        'payment_method' => 'Mpesa',

                                    ]);
                                    $updateB = Invoice::where('id', $getIn->id)->where('status', 0)->update(['balance' => $currentBal]);
                                    $updateIB = Payment::where('invoice_id', $getIn->id)->where('id', $createPay1->id)->update(['invoice_balance' => $currentBal]);
                                    $updateInvoicePayment = Invoice::where('id', $getIn->id)->where('status', 0)->update(['payment_id' => $createPay1->id]);
                                    $updateC = Invoice::where('id', $getIn->id)->where('status', 0)->update(['mpesa_amount' => -($getI->balance)]);
                                    $updateUserA = User::where('id', $getIn->user_id)->update(['amount' => $createPay1->amount]);
                                    $updateUserD = User::where('id', $getIn->user_id)->update(['payment_date' => $createPay1->date]);
                                    $userBal = Invoice::where('user_id', $getIn->user_id)->where('status', 0)->sum('balance');
                                    $updateUserBal = User::where('id', $getIn->user_id)->update(['balance' => $userBal]);
                                    $updateB = Invoice::where('id', $getI->id)->update(['balance' => 0]);
                                    $getMinUs1 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                    $getIn1 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs1)->first();
                                    if ($getIn1->balance == 0) {
                                        $updateCashA = Invoice::where('id', $getIn->id)->where('status', 0)->update(['mpesa_id' => $createPay->id]);
                                        $updateBal = Invoice::where('id', $getIn1->id)->update(['usage_time' => 2147483647]);
                                        $updateStatus = Invoice::where('id', $getIn1->id)->update(['status' => 1]);
                                    } else {
                                        if ($getIn1->balance < 0) {
                                            $updateBal = Invoice::where('id', $getIn1->id)->update(['usage_time' => 2147483647]);
                                            $updateStatus = Invoice::where('id', $getIn1->id)->update(['status' => 1]);
                                            $getMinUs2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                            $getIn2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs2)->first();
                                            $getI2 = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                            if ($getIn2) {
                                                $currentBal1 = $getIn2->balance + $getI2->balance;
                                                $createP = Payment::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'invoice_id' => $getIn2->id,
                                                    'reference' => $request->reference,
                                                    'date' => $dateFormat,
                                                    'amount' => $getI2->balance * -1,
                                                    'status' => 1,
                                                    'payment_method' => 'Mpesa',
                                                ]);
                                                $updateB2 = Invoice::where('id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['balance' => $currentBal1]);
                                                $updateIB2 = Payment::where('invoice_id', $getIn2->id)->where('id', $createP->id)->update(['invoice_balance' => $currentBal1]);
                                                $updateC2 = Invoice::where('user_id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['mpesa_amount' => -($getI2->balance)]);
                                                $updatePaymentId = Invoice::where('user_id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['payment_id' => $createP->id]);
                                                $updateUserA2 = User::where('id', $getIn2->user_id)->update(['amount' => $createP->amount]);
                                                $updateUserD2 = User::where('id', $getIn2->user_id)->update(['payment_date' => $createP->date]);
                                                $userBal1 = Invoice::where('user_id', $getIn2->user_id)->where('status', 0)->sum('balance');
                                                $updateUserBal1 = User::where('id', $getIn2->user_id)->update(['balance' => $userBal1]);
                                                $updateB2 = Invoice::where('id', $getI2->id)->update(['balance' => 0]);
                                                $getMinUs2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                                $getIn2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs2)->first();
                                                if ($getIn2->balance == 0) {
                                                    $updateBal = Invoice::where('id', $getIn2->id)->update(['usage_time' => 2147483647]);
                                                    $updateStatus = Invoice::where('id', $getIn2->id)->update(['status' => 1]);
                                                } else {
                                                    if ($getIn2->balance < 0) {
                                                        $updateBal = Invoice::where('id', $getIn2->id)->update(['usage_time' => 2147483647]);
                                                        $updateStatus = Invoice::where('id', $getIn2->id)->update(['status' => 1]);
                                                        $getMinUs3 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                                        $getIn3 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs3)->first();
                                                        $getI3 = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                                        if ($getIn3) {
                                                            $currentBal2 = $getIn3->balance + $getI3->balance;
                                                            $createP1 = Payment::create([
                                                                'invoice_id' => $getIn3->id,
                                                                'user_id' => $getUserIdentification->id,
                                                                'reference' => $request->reference,
                                                                'date' => $dateFormat,
                                                                'amount' => $getI3->balance * -1,
                                                                'status' => 1,
                                                                'payment_method' => 'Mpesa',
                                                                'currentMonth' =>$currentMonth,
                                                            ]);
                                                            $updateB2 = Invoice::where('id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['balance' => $currentBal2]);
                                                            $updateIB2 = Payment::where('invoice_id', $getIn3->id)->where('id', $createP1->id)->update(['invoice_balance' => $currentBal2]);
                                                            $updateCashA2 = Invoice::where('id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['payment_id' => $createP1->id]);
                                                            $updateC2 = Invoice::where('user_id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['mpesa_amount' => -($getI3->balance)]);
                                                            $updateUserA2 = User::where('id', $getIn3->user_id)->update(['amount' => $createP1->amount]);
                                                            $updateUserD2 = User::where('id', $getIn3->user_id)->update(['payment_date' => $createP1->date]);
                                                            $userBal1 = Invoice::where('user_id', $getIn3->user_id)->where('status', 0)->sum('balance');
                                                            $updateUserBal1 = User::where('id', $getIn3->user_id)->update(['balance' => $userBal1]);
                                                            $updateB2 = Invoice::where('id', $getI3->id)->update(['balance' => 0]);
                                                        } else {
                                                            $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI3->balance]);

                                                        }
                                                    }

                                                }
                                            } else {
                                                $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI2->balance]);

                                            }

                                        }

                                    }
                                } else {
                                    $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI->balance]);

                                }

                            }

                        }

                }
                else {
                            $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $cleanedAccountNumber,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $cleanedAccountNumber,
                            'amount' => $request->TransAmount,
                            
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            ]);
                            

                            if($getUserIdentification){
                            $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                            $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPayment->originationTime]);
                            $getUser = User::find($getUserIdentification->id);
                            $getBalance = $getUser->balance;
                            $currentBalance = $getUser->balance - $request->TransAmount;
                            $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                            
                            $getMessageDate = Invoice::where('user_id', $getUserIdentification->id)->where('statas',0)->first();
                            $dateFor = Carbon::parse($getMessageDate->two_days_before);
                            $addMonth = $dateFor->addMonth();
                            $dateForm = Carbon::parse($getMessageDate->one_day_before);
                            $addOneMonth = $dateForm->addMonth();
                            $updateInvoice = Invoice::where('id', $getMessageDate->id)->update([
                                                    'two_days_before' => $addMonth,
                                                    'one_day_before' => $addOneMonth,
                                                ]);
                            }
                            $updateMessagePaidTwo = Invoice::where('user_id', $getUserIdentification->id)->update([
                                'two_days_before_status' => 1,
                                'due_date_status' => 1,
                                ]);
                            $createLogEleven = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 11,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                     


                }
                
            }


            }
            else{
                            $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $cleanedAccountNumber,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $cleanedAccountNumber,
                            'amount' => $request->TransAmount,
                            
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            'tillNumber' =>$request->BusinessShortCode,
                            ]);
                            

               

            }

     

    }
    public function storeWebhookThree(Request $request)
    {
        Log::info('Fourth Paybill');
        Log::info($request->all());
        
      $dateFormats = $request->TransTime;
        $dateFormat = Carbon::parse($dateFormats);
        $dateNow = Carbon::now();
        $currentMonth = date('m');
        $currentYear = date('Y');
        $accountNumber = $request->BillRefNumber;
        $cleanedAccountNumber = str_replace(' ', '', $accountNumber);
            $getUserIdentification = User::where('phone',$cleanedAccountNumber)->first();
            $getInvoice = null;
            if($getUserIdentification){
                            if($getUserIdentification->invoice === 0){
                $getInvoice = Invoice::where('user_id', $getUserIdentification->id)->first();
                        $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $getUserIdentification->first_name,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $getUserIdentification->phone,
                            'amount' => $request->TransAmount,
                            'invoice_id' => $getInvoice->id,
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            'tillNumber' =>$request->BusinessShortCode,

                        ]);
                                dd('ok');

                        $createPay = Payment::create([
                            'user_id' => $getUserIdentification->id,
                            'invoice_id' => $getInvoice->id,
                            'reference' => $createPayment->reference,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                            'status' => 1,
                            'payment_method' => 'Mpesa',
                            'currentMonth' =>$currentMonth,
                        ]);
                          $createLog = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 0,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                        $currentBalance = $getUserIdentification->balance - $createPayment->amount;
                        $updateStatus = Invoice::where('user_id', $getUserIdentification->id)->update(['status' => 1]);
                        $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPay->date]);
                        $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                        $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                        $currentDate = $createPay->date;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = Carbon::parse($nextD)->endOfDay();
                        $dateFor = Carbon::parse($nextDate)->startOfDay();
                        $oneDayBefore = $dateFor->subDays(1);
                        $updateInvoiceMDate = Invoice::where('user_id', $getUserIdentification->id)->update(['one_day_before'=>$oneDayBefore]);
                        $updateDueDate = User::where('id', $getUserIdentification->id)->update(['due_date' => $nextDate]);
                        $updateUserInvoice = User::where('id', $getUserIdentification->id)->update(['invoice'=>null]);
                          try{
                                            $config = new Config([
                                                'host' => $getUserIdentification->mik->ip,
                                                'user' => $getUserIdentification->mik->user,
                                                'pass' => $getUserIdentification->mik->password,
                                                'port' => 8728,
                                        ]);
                                        $client = new Client($config);
                                        $mikId = $getUserIdentification->mikrotik_id;

                                            // Create a query for the /ppp/profile/print command
                                        
                                            $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to enable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'no');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'false']);
                                                $createLogOne = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 1,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            
                                            
                                      
                                }
                                    catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('payment paid but no connection');
                                            $cache = Cache::create([
                                                'user_id' => $getUserIdentification->id,
                                                'status' => 1,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }

        


            }
            else{
                       if($getUserIdentification){
                $userDueDate = Carbon::parse($getUserIdentification->due_date);
                $getInvoice = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
            }
            
                
                if (!is_null($getInvoice)) {
                        $currentBal = 1500 - $request->TransAmount;
                        if($currentBal > 0){
                            $currentBalance = $currentBal;
                        }
                        else{
                            $currentBalance = 0;
                        }
                        $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $getUserIdentification->first_name,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $getUserIdentification->phone,
                            'amount' => $request->TransAmount,
                            'invoice_id' => $getInvoice->id,
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,

                        ]);
                        $createPay = Payment::create([
                            'user_id' => $getUserIdentification->id,
                            'invoice_id' => $getInvoice->id,
                            'reference' => $createPayment->reference,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                            'status' => 1,
                            'payment_method' => 'Mpesa',
                            'currentMonth' =>$currentMonth,
                        ]);
                          $createLog = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 0,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                        $updateInvoiceBalance = Invoice::where('id', $getInvoice->id)->update(['balance' => $currentBalance]);
                        $updateInvoicePaymentId = Invoice::where('id', $getInvoice->id)->update(['payment_id' => $createPay->id]);
                        $updateInvoiceMId = Invoice::where('id', $getInvoice->id)->update(['mpesa_id' => $createPayment->id]);
                        $updateInvoiceMAmount = Invoice::where('id', $getInvoice->id)->update(['mpesa_amount' => $createPayment->amount]);
                        $updateIBalance = Payment::where('id', $createPay->id)->update(['invoice_balance' => $currentBalance]);
                        $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                        $updateUserProfileAmount = User::where('id', $getUserIdentification->id)->update(['package_amount' => $createPayment->amount]);
                        $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPay->date]);
                        $getUser = User::where('mikrotik_id',$getUserIdentification->mikrotik_id)->value('dis_status');
                        if($getUser=='true'){
                        $currentDate = $createPay->date;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = $nextD->addDay();
                        }
                        else{
                        $currentDate = $userDueDate;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = $nextD->addDay();
                        }
                        
                        

                        $updateDueDate = User::where('id', $getUserIdentification->id)->update(['due_date' => $nextDate]);
                        $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                        $getInv = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
                        $dateForm = Carbon::parse($nextDate);
                        $twoDaysBefore = $dateForm->subDays(3);
                        
                        $updateInvoiceMessageDate = Invoice::where('id',$getInv->id)->update(['two_days_before'=>$twoDaysBefore]);
                        $dateFor = Carbon::parse($nextDate);
                        $oneDayBefore = $dateFor->subDays(1);
                        $updateInvoiceMDate = Invoice::where('id',$getInv->id)->update(['one_day_before'=>$oneDayBefore]);
                        if ($request->TransAmount >= 1500 || $request->TransAmount == 1 || $request->TransAmount == 2) {
                            $updateBal = Invoice::where('id', $getInv->id)->update(['usage_time' => 2147483647]);
                            $updateStatus = Invoice::where('id', $getInv->id)->update(['status' => 1]);
                               $getLatestInvoice = Invoice::where('id', $getInv->id)->first();
                                $getPreviousInvoices = Invoice::where('id','!=',$getLatestInvoice->id)->where('user_id',$getUserIdentification->id)->get();
                                foreach($getPreviousInvoices as $getPreviousInvoice){
                                    $updateInvoiceStatas = invoice::where('id',$getPreviousInvoice->id)->update(['statas'=>1]);
                                }
                                if($request->TransAmount>=1500 && $request->TransAmount < 2000){
                                    $bandwidth = '8MBPS';
                                }
                                if($request->TransAmount>=2000 && $request->TransAmount < 2500){
                                    $bandwidth = '15MBPS';
                                }
                                if($request->TransAmount>=2500 && $request->TransAmount < 3000){
                                    $bandwidth = '20MBPS';
                                }
                                if($request->TransAmount>=3000 && $request->TransAmount < 3500){
                                    $bandwidth = '30MBPS';
                                }
                                if($request->TransAmount>=9600 && $request->TransAmount < 10000){
                                    $bandwidth = '80MBPS';
                                }
                            
                                if($request->TransAmount==1){
                                    $bandwidth = '6MBPS';
                                }
                                if($request->TransAmount==2){
                                    $bandwidth = '8MBPS';
                                }
                                $updateUserProfile = User::where('id', $getUserIdentification->id)->update(['last_name' => $bandwidth]);
                                
                                // Get the MikroTik API client using the configured facade
                            try{
                                            $config = new Config([
                                                'host' => $getUserIdentification->mik->ip,
                                                'user' => $getUserIdentification->mik->user,
                                                'pass' => $getUserIdentification->mik->password,
                                                'port' => 8728,
                                        ]);
                                        $client = new Client($config);
                                        $mikId = $getUserIdentification->mikrotik_id;

                                            // Create a query for the /ppp/profile/print command
                                            $getUser = User::where('mikrotik_id',$getUserIdentification->mikrotik_id)->value('dis_status');
                                            if($getUser=='true'){
                                            $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to disable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'no');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'false']);
                                                $createLogOne = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 1,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            
                                            }
                                            else{
                                                $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to disable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'yes');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'true']);
                                             $createLogTwo = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 2,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            }
                                }
                                    catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('payment paid but no connection');
                                            $cache = Cache::create([
                                                'user_id' => $getUserIdentification->id,
                                                'status' => 1,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }
                                            
                                        try {
                                                    // Get the MikroTik API client using the configured facade
                                                    $config = new Config([
                                                        'host' => $getUserIdentification->mik->ip,
                                                        'user' => $getUserIdentification->mik->user,
                                                        'pass' => $getUserIdentification->mik->password,
                                                        'port' => 8728,
                                                ]);
                                                $client = new Client($config);
                                                $query = (new Query('/ppp/secret/print'))->where('.id', $getUserIdentification->mikrotik_id);
                                                $secrets = $client->query($query)->read();
                                                // $secrets will be an array containing the user's details if found.
                                                
                                                if (!empty($secrets)) {
                                                $secretId = $secrets[0]['.id']; // Get the ID of the first matching user

                                                $updateQuery = (new Query('/ppp/secret/set'))
                                                    ->equal('.id', $secretId)
                                                    ->equal('profile', $bandwidth); // Change the assigned profile
                                                    // ->equal('comment', 'Updated by Laravel'); // Add or change comments

                                                $client->query($updateQuery)->read(); // Execute the update
                                                
                                            }
                                    
                                                    
                                            
                                        

                                        } catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('Paid but profile not updated');
                                            $cache = Cache::create([
                                                'user_id' => $getUser->id,
                                                'status' => 3,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }
                                                                            

                        } else {

                            if ($getInv->balance < 0) {
                                Log::info('Paid less');
                                dd('paid less');
                                $updateBal = Invoice::where('id', $getInv->id)->update(['usage_time' => 2147483647]);
                                $updateStatus = Invoice::where('id', $getInv->id)->update(['status' => 1]);
                                $getIn = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
                                $getI = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                if ($getIn) {
                                    $currentBal = $getIn->balance + $getI->balance;
                                    $createPay1 = Payment::create([
                                        'user_id' => $getUserIdentification->id,
                                        'invoice_id' => $getIn->id,
                                        'reference' => $request->reference,
                                        'date' => $dateFormat,
                                        'amount' => $getI->balance * -1,
                                        'status' => 1,
                                        'payment_method' => 'Mpesa',

                                    ]);
                                    $updateB = Invoice::where('id', $getIn->id)->where('status', 0)->update(['balance' => $currentBal]);
                                    $updateIB = Payment::where('invoice_id', $getIn->id)->where('id', $createPay1->id)->update(['invoice_balance' => $currentBal]);
                                    $updateInvoicePayment = Invoice::where('id', $getIn->id)->where('status', 0)->update(['payment_id' => $createPay1->id]);
                                    $updateC = Invoice::where('id', $getIn->id)->where('status', 0)->update(['mpesa_amount' => -($getI->balance)]);
                                    $updateUserA = User::where('id', $getIn->user_id)->update(['amount' => $createPay1->amount]);
                                    $updateUserD = User::where('id', $getIn->user_id)->update(['payment_date' => $createPay1->date]);
                                    $userBal = Invoice::where('user_id', $getIn->user_id)->where('status', 0)->sum('balance');
                                    $updateUserBal = User::where('id', $getIn->user_id)->update(['balance' => $userBal]);
                                    $updateB = Invoice::where('id', $getI->id)->update(['balance' => 0]);
                                    $getMinUs1 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                    $getIn1 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs1)->first();
                                    if ($getIn1->balance == 0) {
                                        $updateCashA = Invoice::where('id', $getIn->id)->where('status', 0)->update(['mpesa_id' => $createPay->id]);
                                        $updateBal = Invoice::where('id', $getIn1->id)->update(['usage_time' => 2147483647]);
                                        $updateStatus = Invoice::where('id', $getIn1->id)->update(['status' => 1]);
                                    } else {
                                        if ($getIn1->balance < 0) {
                                            $updateBal = Invoice::where('id', $getIn1->id)->update(['usage_time' => 2147483647]);
                                            $updateStatus = Invoice::where('id', $getIn1->id)->update(['status' => 1]);
                                            $getMinUs2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                            $getIn2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs2)->first();
                                            $getI2 = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                            if ($getIn2) {
                                                $currentBal1 = $getIn2->balance + $getI2->balance;
                                                $createP = Payment::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'invoice_id' => $getIn2->id,
                                                    'reference' => $request->reference,
                                                    'date' => $dateFormat,
                                                    'amount' => $getI2->balance * -1,
                                                    'status' => 1,
                                                    'payment_method' => 'Mpesa',
                                                ]);
                                                $updateB2 = Invoice::where('id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['balance' => $currentBal1]);
                                                $updateIB2 = Payment::where('invoice_id', $getIn2->id)->where('id', $createP->id)->update(['invoice_balance' => $currentBal1]);
                                                $updateC2 = Invoice::where('user_id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['mpesa_amount' => -($getI2->balance)]);
                                                $updatePaymentId = Invoice::where('user_id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['payment_id' => $createP->id]);
                                                $updateUserA2 = User::where('id', $getIn2->user_id)->update(['amount' => $createP->amount]);
                                                $updateUserD2 = User::where('id', $getIn2->user_id)->update(['payment_date' => $createP->date]);
                                                $userBal1 = Invoice::where('user_id', $getIn2->user_id)->where('status', 0)->sum('balance');
                                                $updateUserBal1 = User::where('id', $getIn2->user_id)->update(['balance' => $userBal1]);
                                                $updateB2 = Invoice::where('id', $getI2->id)->update(['balance' => 0]);
                                                $getMinUs2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                                $getIn2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs2)->first();
                                                if ($getIn2->balance == 0) {
                                                    $updateBal = Invoice::where('id', $getIn2->id)->update(['usage_time' => 2147483647]);
                                                    $updateStatus = Invoice::where('id', $getIn2->id)->update(['status' => 1]);
                                                } else {
                                                    if ($getIn2->balance < 0) {
                                                        $updateBal = Invoice::where('id', $getIn2->id)->update(['usage_time' => 2147483647]);
                                                        $updateStatus = Invoice::where('id', $getIn2->id)->update(['status' => 1]);
                                                        $getMinUs3 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                                        $getIn3 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs3)->first();
                                                        $getI3 = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                                        if ($getIn3) {
                                                            $currentBal2 = $getIn3->balance + $getI3->balance;
                                                            $createP1 = Payment::create([
                                                                'invoice_id' => $getIn3->id,
                                                                'user_id' => $getUserIdentification->id,
                                                                'reference' => $request->reference,
                                                                'date' => $dateFormat,
                                                                'amount' => $getI3->balance * -1,
                                                                'status' => 1,
                                                                'payment_method' => 'Mpesa',
                                                                'currentMonth' =>$currentMonth,
                                                            ]);
                                                            $updateB2 = Invoice::where('id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['balance' => $currentBal2]);
                                                            $updateIB2 = Payment::where('invoice_id', $getIn3->id)->where('id', $createP1->id)->update(['invoice_balance' => $currentBal2]);
                                                            $updateCashA2 = Invoice::where('id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['payment_id' => $createP1->id]);
                                                            $updateC2 = Invoice::where('user_id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['mpesa_amount' => -($getI3->balance)]);
                                                            $updateUserA2 = User::where('id', $getIn3->user_id)->update(['amount' => $createP1->amount]);
                                                            $updateUserD2 = User::where('id', $getIn3->user_id)->update(['payment_date' => $createP1->date]);
                                                            $userBal1 = Invoice::where('user_id', $getIn3->user_id)->where('status', 0)->sum('balance');
                                                            $updateUserBal1 = User::where('id', $getIn3->user_id)->update(['balance' => $userBal1]);
                                                            $updateB2 = Invoice::where('id', $getI3->id)->update(['balance' => 0]);
                                                        } else {
                                                            $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI3->balance]);

                                                        }
                                                    }

                                                }
                                            } else {
                                                $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI2->balance]);

                                            }

                                        }

                                    }
                                } else {
                                    $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI->balance]);

                                }

                            }

                        }

                }
                else {
                            $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $cleanedAccountNumber,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $cleanedAccountNumber,
                            'amount' => $request->TransAmount,
                            
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            ]);
                            

                            if($getUserIdentification){
                            $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                            $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPayment->originationTime]);
                            $getUser = User::find($getUserIdentification->id);
                            $getBalance = $getUser->balance;
                            $currentBalance = $getUser->balance - $request->TransAmount;
                            $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                            
                            $getMessageDate = Invoice::where('user_id', $getUserIdentification->id)->where('statas',0)->first();
                            $dateFor = Carbon::parse($getMessageDate->two_days_before);
                            $addMonth = $dateFor->addMonth();
                            $dateForm = Carbon::parse($getMessageDate->one_day_before);
                            $addOneMonth = $dateForm->addMonth();
                            $updateInvoice = Invoice::where('id', $getMessageDate->id)->update([
                                                    'two_days_before' => $addMonth,
                                                    'one_day_before' => $addOneMonth,
                                                ]);
                            }
                            $updateMessagePaidTwo = Invoice::where('user_id', $getUserIdentification->id)->update([
                                'two_days_before_status' => 1,
                                'due_date_status' => 1,
                                ]);
                            $createLogEleven = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 11,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                     


                }
                
            }


            }
            else{
                            $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $cleanedAccountNumber,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $cleanedAccountNumber,
                            'amount' => $request->TransAmount,
                            
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            'tillNumber' =>$request->BusinessShortCode,
                            ]);
                            

               

            }

     

    }
    public function storeWebhookFour(Request $request)
    {

        Log::info('Fiveth Paybill');
        Log::info($request->all());
        
      $dateFormats = $request->TransTime;
        $dateFormat = Carbon::parse($dateFormats);
        $dateNow = Carbon::now();
        $currentMonth = date('m');
        $currentYear = date('Y');
        $accountNumber = $request->BillRefNumber;
        $cleanedAccountNumber = str_replace(' ', '', $accountNumber);
            $getUserIdentification = User::where('phone',$cleanedAccountNumber)->first();
            $getInvoice = null;
            if($getUserIdentification){
                            if($getUserIdentification->invoice === 0){
                $getInvoice = Invoice::where('user_id', $getUserIdentification->id)->first();
                        $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $getUserIdentification->first_name,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $getUserIdentification->phone,
                            'amount' => $request->TransAmount,
                            'invoice_id' => $getInvoice->id,
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            'tillNumber' =>$request->BusinessShortCode,

                        ]);
                                dd('ok');

                        $createPay = Payment::create([
                            'user_id' => $getUserIdentification->id,
                            'invoice_id' => $getInvoice->id,
                            'reference' => $createPayment->reference,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                            'status' => 1,
                            'payment_method' => 'Mpesa',
                            'currentMonth' =>$currentMonth,
                        ]);
                          $createLog = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 0,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                        $currentBalance = $getUserIdentification->balance - $createPayment->amount;
                        $updateStatus = Invoice::where('user_id', $getUserIdentification->id)->update(['status' => 1]);
                        $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPay->date]);
                        $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                        $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                        $currentDate = $createPay->date;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = Carbon::parse($nextD)->endOfDay();
                        $dateFor = Carbon::parse($nextDate)->startOfDay();
                        $oneDayBefore = $dateFor->subDays(1);
                        $updateInvoiceMDate = Invoice::where('user_id', $getUserIdentification->id)->update(['one_day_before'=>$oneDayBefore]);
                        $updateDueDate = User::where('id', $getUserIdentification->id)->update(['due_date' => $nextDate]);
                        $updateUserInvoice = User::where('id', $getUserIdentification->id)->update(['invoice'=>null]);
                          try{
                                            $config = new Config([
                                                'host' => $getUserIdentification->mik->ip,
                                                'user' => $getUserIdentification->mik->user,
                                                'pass' => $getUserIdentification->mik->password,
                                                'port' => 8728,
                                        ]);
                                        $client = new Client($config);
                                        $mikId = $getUserIdentification->mikrotik_id;

                                            // Create a query for the /ppp/profile/print command
                                        
                                            $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to enable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'no');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'false']);
                                                $createLogOne = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 1,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            
                                            
                                      
                                }
                                    catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('payment paid but no connection');
                                            $cache = Cache::create([
                                                'user_id' => $getUserIdentification->id,
                                                'status' => 1,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }

        


            }
            else{
                       if($getUserIdentification){
                $userDueDate = Carbon::parse($getUserIdentification->due_date);
                $getInvoice = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
            }
            
                
                if (!is_null($getInvoice)) {
                        $currentBal = 1500 - $request->TransAmount;
                        if($currentBal > 0){
                            $currentBalance = $currentBal;
                        }
                        else{
                            $currentBalance = 0;
                        }
                        $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $getUserIdentification->first_name,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $getUserIdentification->phone,
                            'amount' => $request->TransAmount,
                            'invoice_id' => $getInvoice->id,
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,

                        ]);
                        $createPay = Payment::create([
                            'user_id' => $getUserIdentification->id,
                            'invoice_id' => $getInvoice->id,
                            'reference' => $createPayment->reference,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                            'status' => 1,
                            'payment_method' => 'Mpesa',
                            'currentMonth' =>$currentMonth,
                        ]);
                          $createLog = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 0,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                        $updateInvoiceBalance = Invoice::where('id', $getInvoice->id)->update(['balance' => $currentBalance]);
                        $updateInvoicePaymentId = Invoice::where('id', $getInvoice->id)->update(['payment_id' => $createPay->id]);
                        $updateInvoiceMId = Invoice::where('id', $getInvoice->id)->update(['mpesa_id' => $createPayment->id]);
                        $updateInvoiceMAmount = Invoice::where('id', $getInvoice->id)->update(['mpesa_amount' => $createPayment->amount]);
                        $updateIBalance = Payment::where('id', $createPay->id)->update(['invoice_balance' => $currentBalance]);
                        $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                        $updateUserProfileAmount = User::where('id', $getUserIdentification->id)->update(['package_amount' => $createPayment->amount]);
                        $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPay->date]);
                        $getUser = User::where('mikrotik_id',$getUserIdentification->mikrotik_id)->value('dis_status');
                        if($getUser=='true'){
                        $currentDate = $createPay->date;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = $nextD->addDay();
                        }
                        else{
                        $currentDate = $userDueDate;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = $nextD->addDay();
                        }
                        
                        

                        $updateDueDate = User::where('id', $getUserIdentification->id)->update(['due_date' => $nextDate]);
                        $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                        $getInv = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
                        $dateForm = Carbon::parse($nextDate);
                        $twoDaysBefore = $dateForm->subDays(3);
                        
                        $updateInvoiceMessageDate = Invoice::where('id',$getInv->id)->update(['two_days_before'=>$twoDaysBefore]);
                        $dateFor = Carbon::parse($nextDate);
                        $oneDayBefore = $dateFor->subDays(1);
                        $updateInvoiceMDate = Invoice::where('id',$getInv->id)->update(['one_day_before'=>$oneDayBefore]);
                        if ($request->TransAmount >= 1500 || $request->TransAmount == 1 || $request->TransAmount == 2) {
                            $updateBal = Invoice::where('id', $getInv->id)->update(['usage_time' => 2147483647]);
                            $updateStatus = Invoice::where('id', $getInv->id)->update(['status' => 1]);
                               $getLatestInvoice = Invoice::where('id', $getInv->id)->first();
                                $getPreviousInvoices = Invoice::where('id','!=',$getLatestInvoice->id)->where('user_id',$getUserIdentification->id)->get();
                                foreach($getPreviousInvoices as $getPreviousInvoice){
                                    $updateInvoiceStatas = invoice::where('id',$getPreviousInvoice->id)->update(['statas'=>1]);
                                }
                                if($request->TransAmount>=1500 && $request->TransAmount < 2000){
                                    $bandwidth = '8MBPS';
                                }
                                if($request->TransAmount>=2000 && $request->TransAmount < 2500){
                                    $bandwidth = '15MBPS';
                                }
                                if($request->TransAmount>=2500 && $request->TransAmount < 3000){
                                    $bandwidth = '20MBPS';
                                }
                                if($request->TransAmount>=3000 && $request->TransAmount < 3500){
                                    $bandwidth = '30MBPS';
                                }
                                if($request->TransAmount>=9600 && $request->TransAmount < 10000){
                                    $bandwidth = '80MBPS';
                                }
                            
                                if($request->TransAmount==1){
                                    $bandwidth = '6MBPS';
                                }
                                if($request->TransAmount==2){
                                    $bandwidth = '8MBPS';
                                }
                                $updateUserProfile = User::where('id', $getUserIdentification->id)->update(['last_name' => $bandwidth]);
                                
                                // Get the MikroTik API client using the configured facade
                            try{
                                            $config = new Config([
                                                'host' => $getUserIdentification->mik->ip,
                                                'user' => $getUserIdentification->mik->user,
                                                'pass' => $getUserIdentification->mik->password,
                                                'port' => 8728,
                                        ]);
                                        $client = new Client($config);
                                        $mikId = $getUserIdentification->mikrotik_id;

                                            // Create a query for the /ppp/profile/print command
                                            $getUser = User::where('mikrotik_id',$getUserIdentification->mikrotik_id)->value('dis_status');
                                            if($getUser=='true'){
                                            $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to disable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'no');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'false']);
                                                $createLogOne = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 1,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            
                                            }
                                            else{
                                                $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to disable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'yes');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'true']);
                                             $createLogTwo = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 2,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            }
                                }
                                    catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('payment paid but no connection');
                                            $cache = Cache::create([
                                                'user_id' => $getUserIdentification->id,
                                                'status' => 1,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }
                                            
                                        try {
                                                    // Get the MikroTik API client using the configured facade
                                                    $config = new Config([
                                                        'host' => $getUserIdentification->mik->ip,
                                                        'user' => $getUserIdentification->mik->user,
                                                        'pass' => $getUserIdentification->mik->password,
                                                        'port' => 8728,
                                                ]);
                                                $client = new Client($config);
                                                $query = (new Query('/ppp/secret/print'))->where('.id', $getUserIdentification->mikrotik_id);
                                                $secrets = $client->query($query)->read();
                                                // $secrets will be an array containing the user's details if found.
                                                
                                                if (!empty($secrets)) {
                                                $secretId = $secrets[0]['.id']; // Get the ID of the first matching user

                                                $updateQuery = (new Query('/ppp/secret/set'))
                                                    ->equal('.id', $secretId)
                                                    ->equal('profile', $bandwidth); // Change the assigned profile
                                                    // ->equal('comment', 'Updated by Laravel'); // Add or change comments

                                                $client->query($updateQuery)->read(); // Execute the update
                                                
                                            }
                                    
                                                    
                                            
                                        

                                        } catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('Paid but profile not updated');
                                            $cache = Cache::create([
                                                'user_id' => $getUser->id,
                                                'status' => 3,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }
                                                                            

                        } else {

                            if ($getInv->balance < 0) {
                                Log::info('Paid less');
                                dd('paid less');
                                $updateBal = Invoice::where('id', $getInv->id)->update(['usage_time' => 2147483647]);
                                $updateStatus = Invoice::where('id', $getInv->id)->update(['status' => 1]);
                                $getIn = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
                                $getI = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                if ($getIn) {
                                    $currentBal = $getIn->balance + $getI->balance;
                                    $createPay1 = Payment::create([
                                        'user_id' => $getUserIdentification->id,
                                        'invoice_id' => $getIn->id,
                                        'reference' => $request->reference,
                                        'date' => $dateFormat,
                                        'amount' => $getI->balance * -1,
                                        'status' => 1,
                                        'payment_method' => 'Mpesa',

                                    ]);
                                    $updateB = Invoice::where('id', $getIn->id)->where('status', 0)->update(['balance' => $currentBal]);
                                    $updateIB = Payment::where('invoice_id', $getIn->id)->where('id', $createPay1->id)->update(['invoice_balance' => $currentBal]);
                                    $updateInvoicePayment = Invoice::where('id', $getIn->id)->where('status', 0)->update(['payment_id' => $createPay1->id]);
                                    $updateC = Invoice::where('id', $getIn->id)->where('status', 0)->update(['mpesa_amount' => -($getI->balance)]);
                                    $updateUserA = User::where('id', $getIn->user_id)->update(['amount' => $createPay1->amount]);
                                    $updateUserD = User::where('id', $getIn->user_id)->update(['payment_date' => $createPay1->date]);
                                    $userBal = Invoice::where('user_id', $getIn->user_id)->where('status', 0)->sum('balance');
                                    $updateUserBal = User::where('id', $getIn->user_id)->update(['balance' => $userBal]);
                                    $updateB = Invoice::where('id', $getI->id)->update(['balance' => 0]);
                                    $getMinUs1 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                    $getIn1 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs1)->first();
                                    if ($getIn1->balance == 0) {
                                        $updateCashA = Invoice::where('id', $getIn->id)->where('status', 0)->update(['mpesa_id' => $createPay->id]);
                                        $updateBal = Invoice::where('id', $getIn1->id)->update(['usage_time' => 2147483647]);
                                        $updateStatus = Invoice::where('id', $getIn1->id)->update(['status' => 1]);
                                    } else {
                                        if ($getIn1->balance < 0) {
                                            $updateBal = Invoice::where('id', $getIn1->id)->update(['usage_time' => 2147483647]);
                                            $updateStatus = Invoice::where('id', $getIn1->id)->update(['status' => 1]);
                                            $getMinUs2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                            $getIn2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs2)->first();
                                            $getI2 = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                            if ($getIn2) {
                                                $currentBal1 = $getIn2->balance + $getI2->balance;
                                                $createP = Payment::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'invoice_id' => $getIn2->id,
                                                    'reference' => $request->reference,
                                                    'date' => $dateFormat,
                                                    'amount' => $getI2->balance * -1,
                                                    'status' => 1,
                                                    'payment_method' => 'Mpesa',
                                                ]);
                                                $updateB2 = Invoice::where('id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['balance' => $currentBal1]);
                                                $updateIB2 = Payment::where('invoice_id', $getIn2->id)->where('id', $createP->id)->update(['invoice_balance' => $currentBal1]);
                                                $updateC2 = Invoice::where('user_id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['mpesa_amount' => -($getI2->balance)]);
                                                $updatePaymentId = Invoice::where('user_id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['payment_id' => $createP->id]);
                                                $updateUserA2 = User::where('id', $getIn2->user_id)->update(['amount' => $createP->amount]);
                                                $updateUserD2 = User::where('id', $getIn2->user_id)->update(['payment_date' => $createP->date]);
                                                $userBal1 = Invoice::where('user_id', $getIn2->user_id)->where('status', 0)->sum('balance');
                                                $updateUserBal1 = User::where('id', $getIn2->user_id)->update(['balance' => $userBal1]);
                                                $updateB2 = Invoice::where('id', $getI2->id)->update(['balance' => 0]);
                                                $getMinUs2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                                $getIn2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs2)->first();
                                                if ($getIn2->balance == 0) {
                                                    $updateBal = Invoice::where('id', $getIn2->id)->update(['usage_time' => 2147483647]);
                                                    $updateStatus = Invoice::where('id', $getIn2->id)->update(['status' => 1]);
                                                } else {
                                                    if ($getIn2->balance < 0) {
                                                        $updateBal = Invoice::where('id', $getIn2->id)->update(['usage_time' => 2147483647]);
                                                        $updateStatus = Invoice::where('id', $getIn2->id)->update(['status' => 1]);
                                                        $getMinUs3 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                                        $getIn3 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs3)->first();
                                                        $getI3 = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                                        if ($getIn3) {
                                                            $currentBal2 = $getIn3->balance + $getI3->balance;
                                                            $createP1 = Payment::create([
                                                                'invoice_id' => $getIn3->id,
                                                                'user_id' => $getUserIdentification->id,
                                                                'reference' => $request->reference,
                                                                'date' => $dateFormat,
                                                                'amount' => $getI3->balance * -1,
                                                                'status' => 1,
                                                                'payment_method' => 'Mpesa',
                                                                'currentMonth' =>$currentMonth,
                                                            ]);
                                                            $updateB2 = Invoice::where('id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['balance' => $currentBal2]);
                                                            $updateIB2 = Payment::where('invoice_id', $getIn3->id)->where('id', $createP1->id)->update(['invoice_balance' => $currentBal2]);
                                                            $updateCashA2 = Invoice::where('id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['payment_id' => $createP1->id]);
                                                            $updateC2 = Invoice::where('user_id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['mpesa_amount' => -($getI3->balance)]);
                                                            $updateUserA2 = User::where('id', $getIn3->user_id)->update(['amount' => $createP1->amount]);
                                                            $updateUserD2 = User::where('id', $getIn3->user_id)->update(['payment_date' => $createP1->date]);
                                                            $userBal1 = Invoice::where('user_id', $getIn3->user_id)->where('status', 0)->sum('balance');
                                                            $updateUserBal1 = User::where('id', $getIn3->user_id)->update(['balance' => $userBal1]);
                                                            $updateB2 = Invoice::where('id', $getI3->id)->update(['balance' => 0]);
                                                        } else {
                                                            $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI3->balance]);

                                                        }
                                                    }

                                                }
                                            } else {
                                                $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI2->balance]);

                                            }

                                        }

                                    }
                                } else {
                                    $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI->balance]);

                                }

                            }

                        }

                }
                else {
                            $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $cleanedAccountNumber,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $cleanedAccountNumber,
                            'amount' => $request->TransAmount,
                            
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            ]);
                            

                            if($getUserIdentification){
                            $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                            $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPayment->originationTime]);
                            $getUser = User::find($getUserIdentification->id);
                            $getBalance = $getUser->balance;
                            $currentBalance = $getUser->balance - $request->TransAmount;
                            $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                            
                            $getMessageDate = Invoice::where('user_id', $getUserIdentification->id)->where('statas',0)->first();
                            $dateFor = Carbon::parse($getMessageDate->two_days_before);
                            $addMonth = $dateFor->addMonth();
                            $dateForm = Carbon::parse($getMessageDate->one_day_before);
                            $addOneMonth = $dateForm->addMonth();
                            $updateInvoice = Invoice::where('id', $getMessageDate->id)->update([
                                                    'two_days_before' => $addMonth,
                                                    'one_day_before' => $addOneMonth,
                                                ]);
                            }
                            $updateMessagePaidTwo = Invoice::where('user_id', $getUserIdentification->id)->update([
                                'two_days_before_status' => 1,
                                'due_date_status' => 1,
                                ]);
                            $createLogEleven = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 11,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                     


                }
                
            }


            }
            else{
                            $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $cleanedAccountNumber,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $cleanedAccountNumber,
                            'amount' => $request->TransAmount,
                            
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            'tillNumber' =>$request->BusinessShortCode,
                            ]);
                            

               

            }

     

    }
    public function authenticate(Request $request){
        Log::info($request->all());

    }
    public function register(){
         try {
           // Hardcoded Safaricom credentials
    $consumerKey = 'HZKs4kTilx4xoc8CGKgR8t3Jkxe6A5Yp';
    $consumerSecret = 'R2xDmkzkVtBAeU4C';

    $shortCode = '6589582';
    $nominatedNumber = '254707870863';
    $callbackURL = 'https://dolextechnologies.co.ke/api/pull-callback';

    // Generate Access Token
    $tokenResponse = Http::withBasicAuth(
        $consumerKey,
        $consumerSecret
    )->get('https://api.safaricom.co.ke/oauth/v1/generate', [
        'grant_type' => 'client_credentials'
    ]);

    if ($tokenResponse->failed()) {
        return response()->json([
            'success' => false,
            'message' => 'Access token generation failed',
            'error' => $tokenResponse->json()
        ], 400);
    }

    $accessToken = $tokenResponse->json('access_token');

    // Register Pull Transaction URL
    $response = Http::withToken($accessToken)
        ->acceptJson()
        ->post(
            'https://api.safaricom.co.ke/pulltransactions/v1/register',
            [
                'ShortCode' => $shortCode,
                'RequestType' => 'Pull',
                'NominatedNumber' => $nominatedNumber,
                'CallBackURL' => $callbackURL,
            ]
        );

    return response()->json([
        'success' => $response->successful(),
        'safaricom_response' => $response->json(),
        'http_status' => $response->status()
    ], $response->status());

} catch (\Exception $e) {

    return response()->json([
        'success' => false,
        'message' => $e->getMessage()
    ], 500);
}


    }   
        public function storeWebhookHotspot(Request $request)
    {
        $dateFormats = $request->TransTime;
        $dateFormat = Carbon::parse($dateFormats);
        $dateNow = Carbon::now();
        $currentMonth = date('m');
        $currentYear = date('Y');
        $accountNumber = $request->BillRefNumber;
        $phone = $request->BillRefNumber;
        $pattern = '/^(\+?\d{1,4}[- ]?)?\d{10}$/'; 

        if (preg_match($pattern, $phone)) {
                        // String is the correct phone format
                        Log::info('hotspot');
                        Log::info($request->all());
                         $createPayment = Hotspotmpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $request->TransTime,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $request->BillRefNumber,
                            'amount' => $request->TransAmount,
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            'tillNumber' =>$request->BusinessShortCode,

                        ]);
                        $getHotspot = Hotspot::where('phone',$request->BillRefNumber)->first();
                        $createlog = Hotlogs::create([
                            'amount' => $createPayment->amount,
                            'hotspot_id' => $createPayment->senderPhoneNumber,
                            'reason' => 2,
                            'status' => 1,
                            'date' => $dateNow,                           

                        ]);
                        $updateHotspot = Hotspot::where('id',$getHotspot->id)->update(['status' => 1]);
                        try {
                        // 2. Initialize the MikroTik API Client
                        $client = new Client([
                            'host' => '10.50.0.2',
                            'user' => 'admin',
                            'pass' => '123456',
                            'port' => 8728,
                        ]);

                        // 3. Build the query payload targeting /ip/hotspot/user/add
                        $query = new Query('/ip/hotspot/user/add');
                        $query->equal('name', $getHotspot->phone);
                        $query->equal('password', $getHotspot->phone);
                        
                        
                        if (!empty($validated['profile'])) {
                            $query->equal('profile', $validated['profile']);
                        }
                        
                        if (!empty($validated['comment'])) {
                            $query->equal('comment', $validated['comment']);
                        }

                        // 4. Send the request and read the response
                        $response = $client->query($query)->read();

                        // Check if MikroTik returned an error array
                        if (isset($response['after']['message'])) {
                            Log::info('user may already exist');
                           
                        }

                            Log::info('Hotspot user successfully created on MikroTik.');
                    

                    } catch (\Exception $e) {
                        Log::info('Failed to add hotspot user');
                         $cache = Cache::create([
                                'user_id' => $getHotspot->id,
                                'status' => 50,
                            ]);
                    }

                    try {
                        // 2. MikroTik Connection Details
                    $config = [
                            'host' => '10.50.0.2',
                            'user' => 'admin',
                            'pass' => '123456',
                            'port' => 8728,
                    ];

                    
                        $client = new Client($config);

                        // 3. Build the Hotspot Active Login Query
                        $query = (new Query('/ip/hotspot/active/login'))
                            ->equal('user', $getHotspot->phone)
                            ->equal('password', $getHotspot->phone)
                            ->equal('mac-address', $getHotspot->mac)
                            ->equal('ip', $getHotspot->ip);

                        // 4. Send Query to RouterOS
                        $response = $client->query($query)->read();

                        $createlog = Hotlogs::create([
                            'amount' => $createPayment->amount,
                            'hotspot_id' => $createPayment->senderPhoneNumber,
                            'reason' => 3,
                            'status' => 1,
                            'date' => $dateNow,                           

                        ]);
                    Log::info('Hotspot user login in');


                    } catch (\Exception $e) {
                        Log::info('Failed to login hotspot user');
                       $cache = Cache::create([
                                'user_id' => $getHotspot->id,
                                'status' => 51,
                            ]);
                    }
        
            
            }
            else{
                Log::info('First Paybill');
        Log::info($request->all());
        dd('dont proceed');
    if (Mpesa::where('reference', $request->TransID)->exists()) {
    Log::info('Mpesa Exists');
    }
    else{
        Log::info('Mpesa Doesnt Exists');
        $dateFormats = $request->TransTime;
        $dateFormat = Carbon::parse($dateFormats);
        $dateNow = Carbon::now();
        $currentMonth = date('m');
        $currentYear = date('Y');
        $accountNumber = $request->BillRefNumber;
        $cleanedAccountNumber = str_replace(' ', '', $accountNumber);
            $getUserIdentification = User::where('phone',$cleanedAccountNumber)->first();
            $getInvoice = null;
            if($getUserIdentification){
                            if($getUserIdentification->invoice === 0){
                $getInvoice = Invoice::where('user_id', $getUserIdentification->id)->first();
                        $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $getUserIdentification->first_name,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $getUserIdentification->phone,
                            'amount' => $request->TransAmount,
                            'invoice_id' => $getInvoice->id,
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            'tillNumber' =>$request->BusinessShortCode,

                        ]);

                        $createPay = Payment::create([
                            'user_id' => $getUserIdentification->id,
                            'invoice_id' => $getInvoice->id,
                            'reference' => $createPayment->reference,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                            'status' => 1,
                            'payment_method' => 'Mpesa',
                            'currentMonth' =>$currentMonth,
                        ]);
                          $createLog = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 0,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                        $currentBalance = $getUserIdentification->balance - $createPayment->amount;
                        $updateStatus = Invoice::where('user_id', $getUserIdentification->id)->update(['status' => 1]);
                        $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPay->date]);
                        $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                        $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                        $currentDate = $createPay->date;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = Carbon::parse($nextD)->endOfDay();
                        $dateFor = Carbon::parse($nextDate)->startOfDay();
                        $oneDayBefore = $dateFor->subDays(1);
                        $updateInvoiceMDate = Invoice::where('user_id', $getUserIdentification->id)->update(['one_day_before'=>$oneDayBefore]);
                        $updateDueDate = User::where('id', $getUserIdentification->id)->update(['due_date' => $nextDate]);
                        $updateUserInvoice = User::where('id', $getUserIdentification->id)->update(['invoice'=>null]);
                          try{
                                            $config = new Config([
                                                'host' => $getUserIdentification->mik->ip,
                                                'user' => $getUserIdentification->mik->user,
                                                'pass' => $getUserIdentification->mik->password,
                                                'port' => 8728,
                                        ]);
                                        $client = new Client($config);
                                        $mikId = $getUserIdentification->mikrotik_id;

                                            // Create a query for the /ppp/profile/print command
                                        
                                            $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to enable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'no');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'false']);
                                                $createLogOne = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 1,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            
                                            
                                      
                                }
                                    catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('payment paid but no connection');
                                            $cache = Cache::create([
                                                'user_id' => $getUserIdentification->id,
                                                'status' => 1,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }

        


            }
            else{
                       if($getUserIdentification){
                $userDueDate = Carbon::parse($getUserIdentification->due_date);
                $getInvoice = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
            }
            
                
                if (!is_null($getInvoice)) {
                        $currentBal = 1500 - $request->TransAmount;
                        if($currentBal > 0){
                            $currentBalance = $currentBal;
                        }
                        else{
                            $currentBalance = 0;
                        }
                        $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $getUserIdentification->first_name,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $getUserIdentification->phone,
                            'amount' => $request->TransAmount,
                            'invoice_id' => $getInvoice->id,
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,

                        ]);
                        $createPay = Payment::create([
                            'user_id' => $getUserIdentification->id,
                            'invoice_id' => $getInvoice->id,
                            'reference' => $createPayment->reference,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                            'status' => 1,
                            'payment_method' => 'Mpesa',
                            'currentMonth' =>$currentMonth,
                        ]);
                          $createLog = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 0,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                        $updateInvoiceBalance = Invoice::where('id', $getInvoice->id)->update(['balance' => $currentBalance]);
                        $updateInvoicePaymentId = Invoice::where('id', $getInvoice->id)->update(['payment_id' => $createPay->id]);
                        $updateInvoiceMId = Invoice::where('id', $getInvoice->id)->update(['mpesa_id' => $createPayment->id]);
                        $updateInvoiceMAmount = Invoice::where('id', $getInvoice->id)->update(['mpesa_amount' => $createPayment->amount]);
                        $updateIBalance = Payment::where('id', $createPay->id)->update(['invoice_balance' => $currentBalance]);
                        $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                        $updateUserProfileAmount = User::where('id', $getUserIdentification->id)->update(['package_amount' => $createPayment->amount]);
                        $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPay->date]);
                        $getUser = User::where('mikrotik_id',$getUserIdentification->mikrotik_id)->value('dis_status');
                        if($getUser=='true'){
                        $currentDate = $createPay->date;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = $nextD->addDay();
                        }
                        else{
                        $currentDate = $userDueDate;
                        $nextD =  $currentDate->addMonth();
                        $nextDate = $nextD->addDay();
                        }
                        
                        

                        $updateDueDate = User::where('id', $getUserIdentification->id)->update(['due_date' => $nextDate]);
                        $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                        $getInv = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
                        $dateForm = Carbon::parse($nextDate);
                        $twoDaysBefore = $dateForm->subDays(3);
                        
                        $updateInvoiceMessageDate = Invoice::where('id',$getInv->id)->update(['two_days_before'=>$twoDaysBefore]);
                        $dateFor = Carbon::parse($nextDate);
                        $oneDayBefore = $dateFor->subDays(1);
                        $updateInvoiceMDate = Invoice::where('id',$getInv->id)->update(['one_day_before'=>$oneDayBefore]);
                        if ($request->TransAmount >= 1500 || $request->TransAmount == 1 || $request->TransAmount == 2) {
                            $updateBal = Invoice::where('id', $getInv->id)->update(['usage_time' => 2147483647]);
                            $updateStatus = Invoice::where('id', $getInv->id)->update(['status' => 1]);
                               $getLatestInvoice = Invoice::where('id', $getInv->id)->first();
                                $getPreviousInvoices = Invoice::where('id','!=',$getLatestInvoice->id)->where('user_id',$getUserIdentification->id)->get();
                                foreach($getPreviousInvoices as $getPreviousInvoice){
                                    $updateInvoiceStatas = invoice::where('id',$getPreviousInvoice->id)->update(['statas'=>1]);
                                }
                                        if($request->TransAmount>=1500 && $request->TransAmount < 2000){
                                            $bandwidth = '6MBPS';
                                        }
                                        if($request->TransAmount>=2000 && $request->TransAmount < 2500){
                                            $bandwidth = '8MBPS';
                                        }
                                        if($request->TransAmount>=2500 && $request->TransAmount < 3000){
                                            $bandwidth = '10MBPS';
                                        }
                                        if($request->TransAmount>=3000 && $request->TransAmount < 3500){
                                            $bandwidth = '12MBPS';
                                        }
                                        if($request->TransAmount>=3500 && $request->TransAmount < 4000){
                                            $bandwidth = '14MBPS';
                                        }
                                        if($request->TransAmount>=4000 && $request->TransAmount < 4500){
                                            $bandwidth = '16MBPS';
                                        }
                                        if($request->TransAmount>=4500 && $request->TransAmount < 5000){
                                            $bandwidth = '18MBPS';
                                        }
                                        if($request->TransAmount>=5000 && $request->TransAmount > 5000){
                                            $bandwidth = '20MBPS';
                                        }
                                        if($request->TransAmount==1){
                                            $bandwidth = '6MBPS';
                                        }
                                        if($request->TransAmount==2){
                                            $bandwidth = '8MBPS';
                                        }
                                $updateUserProfile = User::where('id', $getUserIdentification->id)->update(['last_name' => $bandwidth]);
                                
                                // Get the MikroTik API client using the configured facade
                            try{
                                            $config = new Config([
                                                'host' => $getUserIdentification->mik->ip,
                                                'user' => $getUserIdentification->mik->user,
                                                'pass' => $getUserIdentification->mik->password,
                                                'port' => 8728,
                                        ]);
                                        $client = new Client($config);
                                        $mikId = $getUserIdentification->mikrotik_id;

                                            // Create a query for the /ppp/profile/print command
                                            $getUser = User::where('mikrotik_id',$getUserIdentification->mikrotik_id)->value('dis_status');
                                            if($getUser=='true'){
                                            $query = new Query('/ppp/profile/print');
                                        
                                            // 2. Build the RouterOS API query to disable the secret
                                            $query = (new Query('/ppp/secret/set'))
                                                ->equal('.id', $mikId)
                                                ->equal('disabled', 'no');

                                            // 3. Send the query and get the response
                                            $response = $client->query($query)->read();

                                            // 4. Handle the response
                                            $update = User::where('mikrotik_id',$mikId)->update(['dis_status'=>'false']);
                                                $createLogOne = Logging::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'reason' => 1,
                                                    'date' => $dateNow,
                                                ]);
                                            
                                            
                                            }
                                        
                                }
                                    catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('payment paid but no connection');
                                            $cache = Cache::create([
                                                'user_id' => $getUserIdentification->id,
                                                'status' => 1,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }
                                            
                                        try {
                                                    // Get the MikroTik API client using the configured facade
                                                    $config = new Config([
                                                        'host' => $getUserIdentification->mik->ip,
                                                        'user' => $getUserIdentification->mik->user,
                                                        'pass' => $getUserIdentification->mik->password,
                                                        'port' => 8728,
                                                ]);
                                                $client = new Client($config);
                                                $query = (new Query('/ppp/secret/print'))->where('.id', $getUserIdentification->mikrotik_id);
                                                $secrets = $client->query($query)->read();
                                                // $secrets will be an array containing the user's details if found.
                                                
                                                if (!empty($secrets)) {
                                                $secretId = $secrets[0]['.id']; // Get the ID of the first matching user

                                                $updateQuery = (new Query('/ppp/secret/set'))
                                                    ->equal('.id', $secretId)
                                                    ->equal('profile', $bandwidth); // Change the assigned profile
                                                    // ->equal('comment', 'Updated by Laravel'); // Add or change comments

                                                $client->query($updateQuery)->read(); // Execute the update
                                                
                                            }
                                    
                                                    
                                            
                                        

                                        } catch (\Exception $e) {
                                            // 5. Handle any connection or API errors
                                            Log::info('Paid but profile not updated');
                                            $cache = Cache::create([
                                                'user_id' => $getUser->id,
                                                'status' => 3,
                                            ]);
                                            return response()->json(['error' => 'Failed to disable PPPoE secret: ' . $e->getMessage()], 500);
                                        }
                                                                            

                        } else {

                            if ($getInv->balance < 0) {
                                Log::info('Paid less');
                                dd('paid less');
                                $updateBal = Invoice::where('id', $getInv->id)->update(['usage_time' => 2147483647]);
                                $updateStatus = Invoice::where('id', $getInv->id)->update(['status' => 1]);
                                $getIn = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->first();
                                $getI = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                if ($getIn) {
                                    $currentBal = $getIn->balance + $getI->balance;
                                    $createPay1 = Payment::create([
                                        'user_id' => $getUserIdentification->id,
                                        'invoice_id' => $getIn->id,
                                        'reference' => $request->reference,
                                        'date' => $dateFormat,
                                        'amount' => $getI->balance * -1,
                                        'status' => 1,
                                        'payment_method' => 'Mpesa',

                                    ]);
                                    $updateB = Invoice::where('id', $getIn->id)->where('status', 0)->update(['balance' => $currentBal]);
                                    $updateIB = Payment::where('invoice_id', $getIn->id)->where('id', $createPay1->id)->update(['invoice_balance' => $currentBal]);
                                    $updateInvoicePayment = Invoice::where('id', $getIn->id)->where('status', 0)->update(['payment_id' => $createPay1->id]);
                                    $updateC = Invoice::where('id', $getIn->id)->where('status', 0)->update(['mpesa_amount' => -($getI->balance)]);
                                    $updateUserA = User::where('id', $getIn->user_id)->update(['amount' => $createPay1->amount]);
                                    $updateUserD = User::where('id', $getIn->user_id)->update(['payment_date' => $createPay1->date]);
                                    $userBal = Invoice::where('user_id', $getIn->user_id)->where('status', 0)->sum('balance');
                                    $updateUserBal = User::where('id', $getIn->user_id)->update(['balance' => $userBal]);
                                    $updateB = Invoice::where('id', $getI->id)->update(['balance' => 0]);
                                    $getMinUs1 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                    $getIn1 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs1)->first();
                                    if ($getIn1->balance == 0) {
                                        $updateCashA = Invoice::where('id', $getIn->id)->where('status', 0)->update(['mpesa_id' => $createPay->id]);
                                        $updateBal = Invoice::where('id', $getIn1->id)->update(['usage_time' => 2147483647]);
                                        $updateStatus = Invoice::where('id', $getIn1->id)->update(['status' => 1]);
                                    } else {
                                        if ($getIn1->balance < 0) {
                                            $updateBal = Invoice::where('id', $getIn1->id)->update(['usage_time' => 2147483647]);
                                            $updateStatus = Invoice::where('id', $getIn1->id)->update(['status' => 1]);
                                            $getMinUs2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                            $getIn2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs2)->first();
                                            $getI2 = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                            if ($getIn2) {
                                                $currentBal1 = $getIn2->balance + $getI2->balance;
                                                $createP = Payment::create([
                                                    'user_id' => $getUserIdentification->id,
                                                    'invoice_id' => $getIn2->id,
                                                    'reference' => $request->reference,
                                                    'date' => $dateFormat,
                                                    'amount' => $getI2->balance * -1,
                                                    'status' => 1,
                                                    'payment_method' => 'Mpesa',
                                                ]);
                                                $updateB2 = Invoice::where('id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['balance' => $currentBal1]);
                                                $updateIB2 = Payment::where('invoice_id', $getIn2->id)->where('id', $createP->id)->update(['invoice_balance' => $currentBal1]);
                                                $updateC2 = Invoice::where('user_id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['mpesa_amount' => -($getI2->balance)]);
                                                $updatePaymentId = Invoice::where('user_id', $getIn2->id)->where('status', 0)->where('usage_time', $getMinUs2)->update(['payment_id' => $createP->id]);
                                                $updateUserA2 = User::where('id', $getIn2->user_id)->update(['amount' => $createP->amount]);
                                                $updateUserD2 = User::where('id', $getIn2->user_id)->update(['payment_date' => $createP->date]);
                                                $userBal1 = Invoice::where('user_id', $getIn2->user_id)->where('status', 0)->sum('balance');
                                                $updateUserBal1 = User::where('id', $getIn2->user_id)->update(['balance' => $userBal1]);
                                                $updateB2 = Invoice::where('id', $getI2->id)->update(['balance' => 0]);
                                                $getMinUs2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                                $getIn2 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs2)->first();
                                                if ($getIn2->balance == 0) {
                                                    $updateBal = Invoice::where('id', $getIn2->id)->update(['usage_time' => 2147483647]);
                                                    $updateStatus = Invoice::where('id', $getIn2->id)->update(['status' => 1]);
                                                } else {
                                                    if ($getIn2->balance < 0) {
                                                        $updateBal = Invoice::where('id', $getIn2->id)->update(['usage_time' => 2147483647]);
                                                        $updateStatus = Invoice::where('id', $getIn2->id)->update(['status' => 1]);
                                                        $getMinUs3 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->min('usage_time');
                                                        $getIn3 = Invoice::where('user_id', $getUserIdentification->id)->where('status', 0)->where('usage_time', $getMinUs3)->first();
                                                        $getI3 = Invoice::where('user_id', $getUserIdentification->id)->where('balance', '<', 0)->first();
                                                        if ($getIn3) {
                                                            $currentBal2 = $getIn3->balance + $getI3->balance;
                                                            $createP1 = Payment::create([
                                                                'invoice_id' => $getIn3->id,
                                                                'user_id' => $getUserIdentification->id,
                                                                'reference' => $request->reference,
                                                                'date' => $dateFormat,
                                                                'amount' => $getI3->balance * -1,
                                                                'status' => 1,
                                                                'payment_method' => 'Mpesa',
                                                                'currentMonth' =>$currentMonth,
                                                            ]);
                                                            $updateB2 = Invoice::where('id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['balance' => $currentBal2]);
                                                            $updateIB2 = Payment::where('invoice_id', $getIn3->id)->where('id', $createP1->id)->update(['invoice_balance' => $currentBal2]);
                                                            $updateCashA2 = Invoice::where('id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['payment_id' => $createP1->id]);
                                                            $updateC2 = Invoice::where('user_id', $getIn3->id)->where('status', 0)->where('usage_time', $getMinUs3)->update(['mpesa_amount' => -($getI3->balance)]);
                                                            $updateUserA2 = User::where('id', $getIn3->user_id)->update(['amount' => $createP1->amount]);
                                                            $updateUserD2 = User::where('id', $getIn3->user_id)->update(['payment_date' => $createP1->date]);
                                                            $userBal1 = Invoice::where('user_id', $getIn3->user_id)->where('status', 0)->sum('balance');
                                                            $updateUserBal1 = User::where('id', $getIn3->user_id)->update(['balance' => $userBal1]);
                                                            $updateB2 = Invoice::where('id', $getI3->id)->update(['balance' => 0]);
                                                        } else {
                                                            $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI3->balance]);

                                                        }
                                                    }

                                                }
                                            } else {
                                                $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI2->balance]);

                                            }

                                        }

                                    }
                                } else {
                                    $updateUserBal1 = User::where('id', $getUserIdentification->id)->update(['balance' => $getI->balance]);

                                }

                            }

                        }

                }
                else {
                            $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $cleanedAccountNumber,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $cleanedAccountNumber,
                            'amount' => $request->TransAmount,
                            
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            ]);
                            

                            if($getUserIdentification){
                            $updateUserAmount = User::where('id', $getUserIdentification->id)->update(['amount' => $createPayment->amount]);
                            $updateUserDate = User::where('id', $getUserIdentification->id)->update(['payment_date' => $createPayment->originationTime]);
                            $getUser = User::find($getUserIdentification->id);
                            $getBalance = $getUser->balance;
                            $currentBalance = $getUser->balance - $request->TransAmount;
                            $updateUserBalance = User::where('id', $getUserIdentification->id)->update(['balance' => $currentBalance]);
                            
                            $getMessageDate = Invoice::where('user_id', $getUserIdentification->id)->where('statas',0)->first();
                            $dateFor = Carbon::parse($getMessageDate->two_days_before);
                            $addMonth = $dateFor->addMonth();
                            $dateForm = Carbon::parse($getMessageDate->one_day_before);
                            $addOneMonth = $dateForm->addMonth();
                            $updateInvoice = Invoice::where('id', $getMessageDate->id)->update([
                                                    'two_days_before' => $addMonth,
                                                    'one_day_before' => $addOneMonth,
                                                ]);
                            }
                            $updateMessagePaidTwo = Invoice::where('user_id', $getUserIdentification->id)->update([
                                'two_days_before_status' => 1,
                                'due_date_status' => 1,
                                ]);
                            $createLogEleven = Logging::create([
                            'user_id' => $getUserIdentification->id,
                            'reason' => 11,
                            'date' => $createPayment->originationTime,
                            'amount' => $createPayment->amount,
                        ]);
                     


                }
                
            }


            }
            else{
                            $createPayment = Mpesa::create([
                            'reference' => $request->TransID,
                            'originationTime' => $dateFormat,
                            'senderFirstName' => $cleanedAccountNumber,
                            'senderMiddleName' => $request->FirstName,
                            'senderPhoneNumber' => $cleanedAccountNumber,
                            'amount' => $request->TransAmount,
                            
                            'currentMonth' =>$currentMonth,
                            'currentYear' =>$currentYear,
                            'tillNumber' =>$request->BusinessShortCode,
                            ]);
                            

               

            }
    }
     


            }
        
    }
}
