# AI Quiz Generator Block - Installation Guide

## Prerequisites
- Moodle 4.0 or higher
- OpenAI API key

## Installation Steps

1. **Upload Plugin**
   - Copy the `block_aiquizgen` folder to your Moodle's `blocks/` directory
   - Or upload as ZIP through Site Administration > Plugins > Install plugins

2. **Configure API Key**
   - Edit the `.env` file in the plugin directory
   - Replace `your_openai_api_key_here` with your actual OpenAI API key

3. **Install Plugin**
   - Go to Site Administration > Notifications
   - Follow the installation prompts to create database tables

4. **Add Block to Courses**
   - Turn editing on in any course
   - Add the "AI Quiz Generator" block to the course page

## Features
- Course-aware quiz generation based on actual course content
- Adaptive difficulty using Item Response Theory (IRT)
- Bloom's Taxonomy integration
- Student performance analytics for educators
- Real-time ability tracking

## Usage
Students can select topics from their current course and generate personalized quizzes that adapt to their learning level.