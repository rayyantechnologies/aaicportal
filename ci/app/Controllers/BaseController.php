<?php
namespace App\Controllers;

/**
 * Class BaseController
 *
 * BaseController provides a convenient place for loading components
 * and performing functions that are needed by all your controllers.
 * Extend this class in any new controllers:
 *     class Home extends BaseController
 *
 * For security be sure to declare any new methods as protected or private.
 *
 * @package CodeIgniter
 */

use CodeIgniter\Controller;

class BaseController extends Controller
{

	/**
	 * An array of helpers to be loaded automatically upon
	 * class instantiation. These helpers will be available
	 * to all other controllers that extend BaseController.
	 *
	 * @var array
	 */
	protected $helpers = [];

	/**
	 * Constructor.
	 */
	public function initController(\CodeIgniter\HTTP\RequestInterface $request, \CodeIgniter\HTTP\ResponseInterface $response, \Psr\Log\LoggerInterface $logger)
	{
		// Do Not Edit This Line
		parent::initController($request, $response, $logger);

		//--------------------------------------------------------------------
		// Preload any models, libraries, etc, here.
		//--------------------------------------------------------------------
		// E.g.:
		// $this->session = \Config\Services::session();
	}

	/**
	 * Render a page using the shared portal chrome.
	 */
	protected function render(string $view, array $data = []): void
	{
		echo view('template/header');
		echo view('template/navbar');
		echo view('template/sidebar');
		echo view($view, $data);
		echo view('template/footer');
		echo view('template/jsfooter');
	}

	/**
	 * Redirect guests back to the login page.
	 *
	 * @return \CodeIgniter\HTTP\RedirectResponse|null
	 */
	protected function denyGuests()
	{
		if (session('logged_in') === true) {
			return null;
		}

		return redirect()->to(base_url());
	}

	/**
	 * Only the super administrator (clearance 99) may continue.
	 *
	 * @return \CodeIgniter\HTTP\RedirectResponse|null
	 */
	protected function denyNonAdmins()
	{
		if ($redirect = $this->denyGuests()) {
			return $redirect;
		}

		if ((int) session('level') === 99) {
			return null;
		}

		session()->setFlashdata('error', 'Administrator access is required for this action.');

		return redirect()->to(base_url('dashboard'));
	}

	/**
	 * Shortcut for the school automation service.
	 */
	protected function schoolService(): \App\Libraries\School
	{
		return new \App\Libraries\School();
	}

}
