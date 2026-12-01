@include('adminPartial.nav')
<title>Active Customers | Henix</title>
<!------ Include the above in your HEAD tag ---------->

        <!-- Sidebar Area End Here -->
        <div class="dashboard-content-one">
            <!-- Breadcubs Area Start Here -->
            <div class="breadcrumbs-area">
                <h3 id="titleAll">Active Customers</h3>
                <ul>
                    <li>
                        <a href="{{url('admin')}}">Home</a>
                    </li>
                    <li id="smallTitleAll">Active Customers ({{App\Models\User::where('dis_status', 'false')->count()}})</li>
                    <a href="{{url('all')}}"><li id="smallTitleAll" style="color:red;">Disconnected Customers ({{App\Models\User::where('dis_status', 'true')->count()}})</li></a>
                </ul>
            </div>
            <!-- Breadcubs Area End Here -->
            <!-- Student Table Area Start Here -->
            <div class="card height-auto">
                <div class="card-body">
                    <div class="heading-layout1">
                    
                        @include('flash-message')
                    
                    </div>
                 
                    <div class="row-fluid" id="customerAll">
                        <div class="col-lg-12 col-12 form-group">
                            <label>Search</label>
                            <input type="text" placeholder="Search" class="form-control" id="myInput">
                        </div>
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover">
                                <thead>
                                <tr>
                                    <th>Connection</th>
                                    <th>Balance</th>
                                    <th>Name</th>
                                    <th>Comment</th>
                                    <th>A/c</th>
                                     <th>Mikrotik</th>
                                    <th>Package</th>
                                    <th>Amount</th>
                                    <th>Phone No:</th>
                                    <th>Due Date</th>
                                   <th>Three Days</th>
                                    <th>One Day</th>

                                    <th>Action</th>
                                </tr>
                                </thead>
                                <tbody id="myTable">
                                @foreach($customers as $customer)
                                <tr>
                                        @if($customer->dis_status=='true')
                                            <td><span class="badge badge-danger">Disconnected</span></td> 
                                            @else
                                            <td><span class="badge badge-success">Active</span></td>
                                        @endif  
                                        
                                        @if($customer->role==50)
                                        <td><span class="badge badge-warning">Sub-Account</span></td>
                                        @else
                                            @if($customer->package_amount==null)
                                                <td><b style="color: red">TERMINATED</b></td>

                                            @elseif($customer->balance<=0)
                                                <td><b style="color: green">Ksh: {{$customer->balance}}</b></td>

                                            @else
                                            <td><b style="color: red">Ksh: {{$customer->balance}}</b></td>

                                            @endif
                                        @endif
                                    @if(\App\Models\Duplicate::where('duplicate_id', $customer->id)->doesntExist())
                                    <td>{{$customer->first_name}}</td>

                                    @else
                                    <td>{{$customer->first_name}} Sub A/c's <span class="badge badge-warning">{{\App\Models\Duplicate::where('duplicate_id', $customer->id)->count()}}</span></td>

                                    @endif
                                    <td>{{$customer->location}}</td>
                                    <td>{{$customer->phone}}</td>
                                    <td>{{$customer->mik->name}} {{$customer->mikrotik_id}}</td>
                                    <td>{{$customer->last_name}}</td>
                                    @if($customer->role==50)
                                        <td><span class="badge badge-warning">Sub-Account</span></td>
                                        @else
                                            @if($customer->amount!=0)
                                                <td>Ksh: {{$customer->amount}}</td>
                                            @else
                                                <td><span class="badge badge-danger">Not Paid</span></td>

                                            @endif
                                        @endif
                                    <td><span class="badge badge-success">{{$customer->phoneOne}}</span></td>

                                    @if(\App\Models\Duplicate::where('user_id', $customer->id)->exists())
                                    <td colspan="2" style="text-align:center;"><span class="badge badge-warning">Sub-Account of {{\App\Models\User::where('id', \App\Models\Duplicate::where('user_id', $customer->id)->value('duplicate_id'))->value('first_name')}} {{\App\Models\User::where('id', \App\Models\Duplicate::where('user_id', $customer->id)->value('duplicate_id'))->value('phone')}}</span></td>
                                    @else
                                            @if($customer->due_date==0)
                                                <td><span class="badge badge-danger">Not Paid</span>
                                                </td>
                                            @else   
                                                <td>{{date('d/m/Y H:i:s',strtotime($customer->due_date))}}</td>
                                            @endif
                                            @if(App\Models\Invoice::where('user_id',$customer->id)->latest('id')->value('status')==0)
                                        <td><span class="badge badge-danger">Disconnected</span></td>
                                        <td><span class="badge badge-danger">Disconnected</span></td>
                                        @else
                                            @if(App\Models\Invoice::where('user_id',$customer->id)->latest('id')->value('two_days_before_status')===null)
                                            <td>{{date('d/m/Y H:i:s',strtotime(App\Models\Invoice::where('user_id',$customer->id)->latest('id')->value('two_days_before')))}}</td>
                                            @elseif(App\Models\Invoice::where('user_id',$customer->id)->latest('id')->value('two_days_before_status')==0)
                                            <td><span class="badge badge-info">Msg Sent</span></td></td>
                                            @else
                                            <td><span class="badge badge-success">Paid</span></td></td>
                                            @endif
                                            @if(App\Models\Invoice::where('user_id',$customer->id)->latest('id')->value('due_date_status')===null)
                                            <td>{{date('d/m/Y H:i:s',strtotime(App\Models\Invoice::where('user_id',$customer->id)->latest('id')->value('one_day_before')))}}</td>
                                            @elseif(App\Models\Invoice::where('user_id',$customer->id)->latest('id')->value('due_date_status')==0)
                                            <td><span class="badge badge-info">Msg Sent</span></td></td>
                                            @else
                                            <td><span class="badge badge-success">Paid</span></td></td>
                                            @endif
                                        @endif
                                        @endif

                                    <td>
                                        
                                        <div class="dropdown">
                                            <a href="#" class="dropdown-toggle" data-toggle="dropdown"
                                            aria-expanded="false">
                                                <span class="flaticon-more-button-of-three-dots"></span>
                                            </a>
                                            <div class="dropdown-menu dropdown-menu-right">
                                                <a class="dropdown-item" href="{{url('customerDetail',$customer->id)}}"><i
                                                        class="fas fa-book-open text-orange-red"></i>View</a>
                                                <a class="dropdown-item" href="{{url('editCustomerDetail',$customer->id)}}"><i
                                                        class="fas fa-edit text-blue"></i>Edit</a>
                                                <form action="{{url('noneActive')}}" method="post">
                                                            @csrf
                                                            <input type="hidden" value="{{$customer->id}}" name="user_id">
                                                            <button type="submit" class="btn-fill-lg btn-gradient-yellow btn-hover-bluedark">Deactivate</button>
                                                        </form>

                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                @endforeach

                            </tbody>
                        </table>
                        </div>
                    </div>
            </div>
            <!-- Student Table Area End Here -->
           <footer class="footer-wrap-layout1">
                <div class="copyright">© Copyrights <a href="#">Henix</a> 2026. All rights reserved. Designed by <a
                        href="#">Henix Technologies</a></div>
            </footer>
        </div>
    </div>
<div class="modal fade" id="west" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="exampleModalLongTitle">ARE YOU SURE</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form action="{{url('deleteC')}}" method="post" id="deleteCustomers">
                @csrf
                <div id="del">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-danger">Delete</button>
                </div>
            </form>
        </div>
    </div>
</div>
<style>
    .select2-container .select2-selection--single{
        height:34px !important;
    }
    .select2-container--default .select2-selection--single{
        border: 1px solid #ccc !important;
        border-radius: 0px !important;
    }

</style>
<!-- jquery-->
<script src="js/jquery-3.3.1.min.js"></script>
<!-- Plugins js -->
<script src="js/plugins.js"></script>
<!-- Popper js -->
<script src="js/popper.min.js"></script>
<!-- Bootstrap js -->
<script src="js/bootstrap.min.js"></script>
<!-- Scroll Up Js -->
<script src="js/jquery.scrollUp.min.js"></script>
<!-- Data Table Js -->
<script src="js/jquery.dataTables.min.js"></script>
<!-- Custom Js -->
<script src="js/main.js"></script>
</body>

<script>
    $(document).on('click','.view',function () {
        $value = $(this).attr('id');
        $.ajax({
            type:"get",
            url:"{{url('delC')}}",
            data:{'id':$value},
            success:function (data) {
                $('#del').html(data);
            },
            error:function (error) {
                console.log(error)
                alert('error')

            }

        });
    });
    $(document).ready(function(){
        $("#myInput").on("keyup", function() {
            var value = $(this).val().toLowerCase();
            $("#myTable tr").filter(function() {
                $(this).toggle($(this).text().toLowerCase().indexOf(value) > -1)
            });
        });
    });


</script>
<!-- Mirrored from www.radiustheme.com/demo/html/psdboss/akkhor/akkhor/all-student.html by HTTrack Website Copier/3.x [XR&CO'2014], Wed, 16 Jun 2021 10:35:18 GMT -->
</html>
