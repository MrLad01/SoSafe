import React from "react";
import SideBar from "../components/SideBar"; 
import BiodataDisplay from "../components/BiodataDisplay";


const AdminDatabase: React.FC = () => {


  return (
    // <div className="flex h-screen bg-gray-100">
    //   {/* Sidebar */}
    //   <SideBar />
    <div className="flex flex-col md:flex-row h-screen overflow-hidden bg-gray-100">
      <SideBar />

      {/* Main Content */}
      <div className="flex-1 min-w-0 flex flex-col h-full overflow-y-auto">
        <BiodataDisplay />
      </div>
    </div>
  );
};

export default AdminDatabase;
