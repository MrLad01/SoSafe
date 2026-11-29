import React from "react";
import SideBar from "../components/SideBar";
import FileUploader from "../components/FileUploader";
import { useAuth } from "../context/AuthContext";

const AdminDashboard: React.FC = () => {
  const { user } = useAuth();

  return (
    <div className="flex flex-col md:flex-row h-screen overflow-hidden bg-gray-100">
      <SideBar />

      <div className="flex-1 min-w-0 flex flex-col">
        <header className="bg-[#006838] text-white font-bold text-center p-3 md:p-4 text-sm sm:text-lg md:text-xl">
          OGUN SO-SAFE CORPS Admin Dashboard
        </header>

        <div className="flex-1 overflow-y-auto p-4 md:p-6 pb-20">
          <div className="font-semibold mb-6">
            <h4 className="text-base md:text-lg">
              Welcome, <span className="text-yellow-500 shadow-sm p-2">{user?.name}</span>
            </h4>
          </div>
         {user?.role === 'superadmin' && ( <FileUploader /> )}
        </div>
      </div>
    </div>
  );
};

export default AdminDashboard;