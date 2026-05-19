<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\PtBooking;
use Illuminate\Http\Request;
use Carbon\Carbon;

class PtBookingController extends Controller
{
    // 1. Hiển thị trang giao diện đặt lịch
    public function index()
    {
        // Lấy danh sách tài khoản có role là 'pt'
        $pts = User::where('role', 'pt')->get(); 
        
        return view('customer.booking_pt', compact('pts'));
    }

    // 2. API lấy các khung giờ bận của PT theo ngày (gọi ngầm từ AJAX)
    public function getBookedSlots(Request $request)
    {
        $request->validate([
            'pt_id' => 'required|exists:user,id', // Khớp bảng 'user' số ít
            'date' => 'required|date|after_or_equal:today',
        ]);

        // Lấy danh sách giờ đã được đặt thành công hoặc đang chờ duyệt của PT đó
        $bookedSlots = PtBooking::where('pt_id', $request->pt_id)
            ->where('booking_date', $request->date)
            ->where('status', '!=', 'cancelled')
            ->get(['start_time', 'end_time']);

        return response()->json($bookedSlots);
    }

    // 3. Xử lý lưu dữ liệu đặt lịch từ khách hàng gửi lên
    public function store(Request $request)
    {
        $request->validate([
            'pt_id' => 'required|exists:user,id',
            'booking_date' => 'required|date|after_or_equal:today',
            'start_time' => 'required',
        ]);

        $startTime = Carbon::parse($request->start_time);
        $endTime = (clone $startTime)->addHour(); // Mỗi ca tập tính tròn 1 tiếng

        // Kiểm tra chống trùng lịch (đề phòng 2 người cùng bấm nút 1 lúc)
        $isConflict = PtBooking::where('pt_id', $request->pt_id)
            ->where('booking_date', $request->booking_date)
            ->where('status', '!=', 'cancelled')
            ->where(function ($query) use ($startTime, $endTime) {
                $query->whereBetween('start_time', [$startTime->format('H:i:s'), $endTime->format('H:i:s')])
                      ->orWhereBetween('end_time', [$startTime->format('H:i:s'), $endTime->format('H:i:s')]);
            })->exists();

        if ($isConflict) {
            return back()->with('error', 'Khung giờ này vừa có người đặt mất rồi. Vui lòng chọn ca khác nhé!');
        }

        // Lưu vào bảng pt_bookings
        PtBooking::create([
            'customer_id' => auth()->id(),
            'pt_id' => $request->pt_id,
            'booking_date' => $request->booking_date,
            'start_time' => $startTime->format('H:i:s'),
            'end_time' => $endTime->format('H:i:s'),
            'status' => 'pending',
            'note' => $request->note,
        ]);

        return back()->with('success', 'Đăng ký lịch riêng với PT thành công! Vui lòng chờ PT duyệt.');
    }
}