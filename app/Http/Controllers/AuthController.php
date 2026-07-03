<?php
namespace App\Http\Controllers;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
class AuthController extends Controller
{
    public function landing(){return view('auth.landing');}
    public function showLogin(){return view('auth.login');}
    public function showRegister(){return view('auth.register');}
    public function register(Request $request){
        $data=$request->validate(['name'=>['required','string','max:255'],'school_id_number'=>['required','digits:8','unique:users,institutional_id'],'email'=>['required','email','unique:users,email'],'password'=>['required','confirmed','min:8']],['school_id_number.digits'=>'The Student ID must contain exactly 8 digits.']);
        $user=User::create(['name'=>$data['name'],'display_name'=>$data['name'],'institutional_id'=>$data['school_id_number'],'email'=>$data['email'],'password'=>Hash::make($data['password']),'role'=>User::ROLE_STUDENT,'account_status'=>'active']);
        Auth::login($user); return redirect()->route('student.dashboard');
    }
    public function login(Request $request){
        $credentials=$request->validate(['email'=>['required','email'],'password'=>['required']]);
        if(!Auth::attempt($credentials)) return back()->withErrors(['email'=>'Invalid email or password.'])->onlyInput('email');
        $request->session()->regenerate();
        if(Auth::user()->account_status!=='active'){Auth::logout();return back()->withErrors(['email'=>'This account is inactive.']);}
        Auth::user()->update(['last_login_at'=>now()]); return redirect()->route('dashboard.redirect');
    }
    public function redirectAfterLogin(){return redirect()->route(match(Auth::user()->role){User::ROLE_STUDENT=>'student.dashboard',User::ROLE_FACULTY=>'faculty.dashboard',User::ROLE_DEAN=>'dean.dashboard',User::ROLE_GUIDANCE_SAO=>'guidance.dashboard',User::ROLE_ADMIN=>'admin.dashboard',default=>abort(403)});}
    public function logout(Request $request){Auth::logout();$request->session()->invalidate();$request->session()->regenerateToken();return redirect()->route('landing');}
}
