import React, { useState, useEffect } from "react";
import { NavLink, useNavigate, useLocation } from "react-router-dom";
import logo from "../assets/logo.webp";
import { Fingerprint, Newspaper, UserPlus, Menu, X, FilePlus } from 'lucide-react';
import { Database } from 'lucide-react';
import { Group } from 'lucide-react';
import { Info } from 'lucide-react';
import { ClipboardList } from 'lucide-react';
import { Contact } from 'lucide-react';
import { Users } from 'lucide-react';
import { Activity } from 'lucide-react';
import { LogOut } from 'lucide-react';
import { useAuth } from '../context/AuthContext';

const SideBar: React.FC = () => {
  const [isModalOpen, setIsModalOpen] = useState(false);
  const navigate = useNavigate(); // Hook for navigation
  const { user } = useAuth();

  const [menuOpen, setMenuOpen] = useState(false);  
  const location = useLocation();

  const roleNames: Record<string, string> = { zonal_admin: 'Zonal Admin', area_admin: 'Area Admin', admin: 'Admin' };
  const u: any = user;
  const place = u && ['zonal_admin', 'area_admin'].includes(u.role) ? u.area : '';
  const responsibility = u && u.role !== 'superadmin'
    ? [roleNames[u.role] ?? u.role, place].filter(Boolean).join(' · ')
    : '';

  const isScoped = user?.role === 'zonal_admin' || user?.role === 'area_admin';

  // close the drawer after navigating
  useEffect(() => { setMenuOpen(false); }, [location.pathname]);

  const handleLogout = () => {
    // Clear any authentication tokens or user data here if necessary
    console.log("User logged out");
    setIsModalOpen(false);
    localStorage.clear();
    sessionStorage.clear();
    navigate("/login"); // Redirect to the login page
  };


  return (
    <>
      {/* ── Phone top bar ── */}
      <div className="md:hidden flex items-center justify-between bg-[#006838] text-white px-4 h-14 shrink-0">
        <button onClick={() => setMenuOpen(true)} aria-label="Open menu" className="p-1">
          <Menu size={26} />
        </button>
        <img src={logo} alt="Logo" className="h-9 w-auto" />
        <span className="w-[26px]" />
      </div>

      {/* ── Dark backdrop (phones only) ── */}
      {menuOpen && (
        <div className="fixed inset-0 z-30 bg-black/50 md:hidden" onClick={() => setMenuOpen(false)} />
      )}

      {/* <div className="w-64 bg-[#006838] text-white text-[0.89rem] h-full flex flex-col relative"> */}
        {/* Logo Section */}
        <aside
          className={`fixed inset-y-0 left-0 z-40 w-64 flex flex-col overflow-y-auto bg-[#006838] text-white text-[0.89rem]
            transition-transform duration-200
            md:static md:z-auto md:h-full md:shrink-0 md:translate-x-0
            ${menuOpen ? 'translate-x-0' : '-translate-x-full'}`}
        >
          <button onClick={() => setMenuOpen(false)} aria-label="Close menu"
                  className="md:hidden absolute top-3 right-3 p-1 text-white/80">
            <X size={22} />
          </button>
          <NavLink to={`/admin`} className="flex justify-center items-center py-4 border-b border-green-800">
            <img src={logo} alt="Logo" className="w-16 h-14 object-cover" />
          </NavLink>

          { responsibility && (
            <div className="mx-4 mb-3 rounded-lg bg-white/10 px-3 py-2 text-xs text-white">
              <span className="opacity-70">Responsible for</span>
              <div className="font-semibold">{responsibility}</div>
            </div>
          )}

          {/* Navigation Links */}
          <ul className="flex-1 p-4 space-y-2">
            
            {!isScoped && (<li>
              <NavLink
                to="/admin/news"
                end
                className={({ isActive }) =>
                  `flex p-2 rounded gap-2 ${isActive ? "bg-green-600" : "hover:bg-green-700 hover:shadow-sm"}`
                }
              >
                <Newspaper />
                News & Updates
              </NavLink>
            </li>)}
            {!isScoped && (<li>
              <NavLink
                to="/admin/agency"
                end
                className={({ isActive }) =>
                  `flex p-2 rounded gap-2 ${isActive ? "bg-green-600" : "hover:bg-green-700 hover:shadow-sm"}`
                }
              >
                <Info />
                Agency
              </NavLink>
            </li>)}
            {!isScoped && (<li>
              <NavLink
                to="/admin/management-team"
                end
                className={({ isActive }) =>
                  `flex p-2 rounded gap-2 ${isActive ? "bg-green-600" : "hover:bg-green-700 hover:shadow-sm"}`
                }
              >
                <ClipboardList />
                Management Team
              </NavLink>
            </li>)}
            {!isScoped && (<li>
              <NavLink
                to="/admin/contact"
                end
                className={({ isActive }) =>
                  `flex p-2 rounded gap-2 ${isActive ? "bg-green-600" : "hover:bg-green-700 hover:shadow-sm"}`
                }
              >
                <Contact />
                Contact
              </NavLink>
            </li>)}
            {!isScoped && (<li>
              <NavLink
                to="/admin/departments"
                end
                className={({ isActive }) =>
                  `flex p-2 rounded gap-2 ${isActive ? "bg-green-600" : "hover:bg-green-700 hover:shadow-sm"}`
                }
              >
                <Group />
                Department
              </NavLink>
            </li>)}
            {!isScoped && (<li>
              <NavLink
                to="/admin/personnel"
                end
                className={({ isActive }) =>
                  `flex p-2 rounded gap-2 ${isActive ? "bg-green-600" : "hover:bg-green-700 hover:shadow-sm"}`
                }
              >
                <Users />
                Personnel
              </NavLink>
            </li>)}
            {user?.role === 'superadmin' && (
              <li>
                <NavLink
                  to="/admin/assign-user"
                  end
                  className={({ isActive }) =>
                    `flex p-2 rounded gap-2 ${isActive ? "bg-green-600" : "hover:bg-green-700 hover:shadow-sm"}`
                  }
                >
                  <UserPlus />
                  Assign User
                </NavLink>
              </li>)}
            {user?.role === 'superadmin' && (  
            <li>
              <NavLink
                to="/admin/zones"
                end
                className={({ isActive }) =>
                  `flex p-2 rounded gap-2 ${isActive ? "bg-green-600" : "hover:bg-green-700 hover:shadow-sm"}`
                }
              >
                <Database />
                Zones
              </NavLink>
            </li>
            )}
            {(user?.role === 'superadmin' || user?.role === 'admin') && (
              <li>
                <NavLink
                  to="/admin/add-member"
                  end
                  className={({ isActive }) =>
                    `flex p-2 rounded gap-2 ${isActive ? "bg-green-600" : "hover:bg-green-700 hover:shadow-sm"}`
                  }
                >
                  <FilePlus />
                  Add Member
                </NavLink>
              </li>
            )}
            <li>
              <NavLink
                to="/admin/database"
                end
                className={({ isActive }) =>
                  `flex p-2 rounded gap-2 ${isActive ? "bg-green-600" : "hover:bg-green-700 hover:shadow-sm"}`
                }
              >
                <Database />
                Database
              </NavLink>
            </li>
            {user?.role === 'superadmin' && (
            <li>
              <NavLink
                to="/admin/biometrics"
                end
                className={({ isActive }) =>
                  `flex p-2 rounded gap-2 ${isActive ? "bg-green-600" : "hover:bg-green-700 hover:shadow-sm"}`
                }
              >
                <Fingerprint />
                Biometrics
              </NavLink>
            </li>
            )}
            {user?.role === 'superadmin' && (
            <li>
              <NavLink
                to="/admin/tracking"
                end
                className={({ isActive }) =>
                  `flex p-2 rounded gap-2 ${isActive ? "bg-green-600" : "hover:bg-green-700 hover:shadow-sm"}`
                }
              >
                <Activity />
                Tracking
              </NavLink>
            </li>
            )}
            <li>
              <button
                onClick={() => setIsModalOpen(true)}
                className="flex gap-2 p-2 w-full text-left rounded hover:bg-green-700 hover:shadow-sm"
              >
                <LogOut />
                Log Out
              </button>
            </li>
          </ul>
        </aside>

        {/* Logout Confirmation Modal */}
        {isModalOpen && (
          // <div className="fixed inset-0 bg-black bg-opacity-50 z-20 flex items-center justify-center">
          //   <div className="bg-white py-8 px-10 rounded shadow-lg">
          <div className="fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
            <div className="bg-white py-8 px-8 sm:px-10 rounded shadow-lg w-full max-w-sm">
              <h3 className="text-xl text-black font-bold mb-4">Confirm Logout</h3>
              <p className="mb-6 text-black">Are you sure you want to log out?</p>
              <div className="flex justify-end space-x-2">
                <button
                  onClick={handleLogout}
                  className="px-6 py-2 bg-green-600 text-white rounded hover:bg-green-700"
                >
                  Yes
                </button>
                <button
                  onClick={() => setIsModalOpen(false)}
                  className="px-6 py-2 bg-gray-300 rounded hover:bg-gray-400"
                >
                  No
                </button>
              </div>
            </div>
          </div>
        )}
      {/* </div> */}
    </>
  );
};

export default SideBar;
