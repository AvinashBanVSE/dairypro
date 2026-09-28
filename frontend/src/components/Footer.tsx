import { Heart, ExternalLink } from 'lucide-react'

export default function Footer() {
  const currentYear = new Date().getFullYear()

  return (
    <footer className="bg-gray-50 border-t border-gray-200">
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="py-3">
          <div className="flex flex-col md:flex-row justify-between items-center space-y-2 md:space-y-0">
            {/* Left side - Copyright */}
            <div className="flex items-center space-x-2 text-sm text-gray-600">
              <span>© {currentYear} Dairy Pro. All rights reserved.</span>
              <span className="hidden md:inline">•</span>
              <span className="hidden md:inline">Made with</span>
              <Heart className="h-4 w-4 text-red-500" />
              <span className="hidden md:inline">for dairy businesses</span>
            </div>

            {/* Center - Quick Links */}
            <div className="flex items-center space-x-6 text-sm text-gray-600">
              <a href="#" className="hover:text-primary-600 transition-colors">
                Privacy Policy
              </a>
              <a href="#" className="hover:text-primary-600 transition-colors">
                Terms of Service
              </a>
              <a href="#" className="hover:text-primary-600 transition-colors">
                Support
              </a>
            </div>

            {/* Right side - Version and Status */}
            <div className="flex items-center space-x-4 text-sm text-gray-500">
              <div className="flex items-center space-x-2">
                <div className="h-2 w-2 bg-green-400 rounded-full"></div>
                <span>System Online</span>
              </div>
              <span className="hidden md:inline">v1.0.0</span>
            </div>
          </div>

          {/* Mobile - Additional Info */}
          <div className="md:hidden mt-3 pt-3 border-t border-gray-200">
            <div className="flex justify-between items-center text-xs text-gray-500">
              <span>Dairy Management System</span>
              <div className="flex items-center space-x-2">
                <ExternalLink className="h-3 w-3" />
                <span>Help Center</span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </footer>
  )
}
